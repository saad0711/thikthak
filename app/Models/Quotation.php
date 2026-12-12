<?php

namespace App\Models;

use App\Enums\BookingStatus;
use App\Enums\QuotationStatus;
use App\Enums\ServiceRequestStatus;
use App\Support\Money;
use Database\Factories\QuotationFactory;
use DomainException;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Facades\DB;

/**
 * F5: a provider's itemized quotation in response to a customer's service request.
 */
class Quotation extends Model
{
    /** @use HasFactory<QuotationFactory> */
    use HasFactory;

    protected $fillable = [
        'service_request_id',
        'provider_profile_id',
        'status',
        'duration_hours',
        'valid_until',
        'notes',
        'submitted_at',
    ];

    protected $attributes = [
        'status' => 'pending',
    ];

    protected function casts(): array
    {
        return [
            'status' => QuotationStatus::class,
            'duration_hours' => 'decimal:2',
            'valid_until' => 'date',
            'submitted_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<ServiceRequest, $this> */
    public function serviceRequest(): BelongsTo
    {
        return $this->belongsTo(ServiceRequest::class);
    }

    /** @return BelongsTo<ProviderProfile, $this> */
    public function providerProfile(): BelongsTo
    {
        return $this->belongsTo(ProviderProfile::class);
    }

    /** @return HasMany<QuoteItem, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(QuoteItem::class);
    }

    /** @return HasOne<Booking, $this> */
    public function booking(): HasOne
    {
        return $this->hasOne(Booking::class);
    }

    /**
     * Derived attribute `/ total` from the class diagram: sum of item subtotals.
     */
    public function total(): float
    {
        $items = $this->relationLoaded('items') ? $this->items : $this->items()->get();

        return round((float) $items->sum(fn (QuoteItem $item) => $item->subtotal()), 2);
    }

    public function totalLabel(): string
    {
        return Money::bdt($this->total());
    }

    public function isExpired(): bool
    {
        return $this->status === QuotationStatus::Pending
            && $this->valid_until !== null
            && $this->valid_until->lt(today());
    }

    /**
     * Active means Pending and not yet past its valid_until date.
     */
    public function isActive(): bool
    {
        return $this->status === QuotationStatus::Pending && ! $this->isExpired();
    }

    public function canBeRevised(): bool
    {
        return $this->isActive() && $this->serviceRequest->canAcceptQuotes();
    }

    public function canBeWithdrawn(): bool
    {
        return $this->status === QuotationStatus::Pending && $this->serviceRequest->canAcceptQuotes();
    }

    public function canBeAccepted(): bool
    {
        return $this->isActive() && $this->serviceRequest->canAcceptQuotes();
    }

    public function canBeRejected(): bool
    {
        return $this->status === QuotationStatus::Pending && $this->serviceRequest->canAcceptQuotes();
    }

    /**
     * Submit a new itemized quotation for a service request.
     * Moves an Open request to Quoted when the first quote arrives.
     *
     * @param  array<string, mixed>  $data
     * @param  array<int, array<string, mixed>>  $items
     */
    public static function submit(ServiceRequest $request, ProviderProfile $provider, array $data, array $items): self
    {
        return DB::transaction(function () use ($request, $provider, $data, $items) {
            $lockedRequest = ServiceRequest::query()->whereKey($request->id)->lockForUpdate()->firstOrFail();

            if (! $provider->isVerified()) {
                throw new DomainException('Only verified providers can submit quotations.');
            }

            if (! $lockedRequest->canAcceptQuotes()) {
                throw new DomainException('This service request is no longer accepting quotations.');
            }

            if ($provider->hasActiveQuoteFor($lockedRequest)) {
                throw new DomainException('You already have an active quotation for this request.');
            }

            $quotation = self::create([
                'service_request_id' => $lockedRequest->id,
                'provider_profile_id' => $provider->id,
                'status' => QuotationStatus::Pending,
                'duration_hours' => $data['duration_hours'],
                'valid_until' => $data['valid_until'],
                'notes' => $data['notes'] ?? null,
                'submitted_at' => now(),
            ]);

            $quotation->syncItems($items);

            if ($lockedRequest->status === ServiceRequestStatus::Open) {
                $lockedRequest->transitionTo(ServiceRequestStatus::Quoted);
            }

            return $quotation->fresh('items');
        });
    }

    /**
     * Revise this active quotation's duration, validity, notes and line items.
     *
     * @param  array<string, mixed>  $data
     * @param  array<int, array<string, mixed>>  $items
     */
    public function revise(array $data, array $items): self
    {
        return DB::transaction(function () use ($data, $items) {
            $lockedQuote = self::query()->with('serviceRequest')->whereKey($this->id)->lockForUpdate()->firstOrFail();

            if (! $lockedQuote->canBeRevised()) {
                throw new DomainException('This quotation can no longer be revised.');
            }

            $lockedQuote->update([
                'duration_hours' => $data['duration_hours'],
                'valid_until' => $data['valid_until'],
                'notes' => $data['notes'] ?? null,
                'submitted_at' => now(),
            ]);

            $lockedQuote->syncItems($items);

            return $lockedQuote->fresh('items');
        });
    }

    /**
     * Withdraw a pending quotation.
     */
    public function withdraw(): self
    {
        if (! $this->canBeWithdrawn()) {
            throw new DomainException('Only pending quotations on open or quoted requests can be withdrawn.');
        }

        $this->status = QuotationStatus::Withdrawn;
        $this->save();

        return $this;
    }

    /**
     * Accept this quotation: creates a Booking, transitions the request to
     * Assigned, and auto-rejects all other pending quotes for the request.
     */
    public function accept(): Booking
    {
        return DB::transaction(function () {
            $lockedQuote = self::query()->with('items')->whereKey($this->id)->lockForUpdate()->firstOrFail();
            $lockedRequest = ServiceRequest::query()->whereKey($lockedQuote->service_request_id)->lockForUpdate()->firstOrFail();
            $lockedQuote->setRelation('serviceRequest', $lockedRequest);

            if (! $lockedQuote->canBeAccepted()) {
                throw new DomainException('This quotation is expired or no longer eligible to be accepted.');
            }

            $lockedQuote->status = QuotationStatus::Accepted;
            $lockedQuote->save();

            self::query()
                ->where('service_request_id', $lockedRequest->id)
                ->where('id', '!=', $lockedQuote->id)
                ->where('status', QuotationStatus::Pending->value)
                ->update(['status' => QuotationStatus::Rejected->value]);

            $lockedRequest->transitionTo(ServiceRequestStatus::Assigned);

            return Booking::create([
                'service_request_id' => $lockedRequest->id,
                'quotation_id' => $lockedQuote->id,
                'customer_id' => $lockedRequest->customer_id,
                'provider_profile_id' => $lockedQuote->provider_profile_id,
                'agreed_price' => $lockedQuote->total(),
                'discount' => 0,
                'status' => BookingStatus::Confirmed,
            ]);
        });
    }

    /**
     * Reject a pending quotation.
     */
    public function reject(): self
    {
        if (! $this->canBeRejected()) {
            throw new DomainException('This quotation cannot be rejected.');
        }

        $this->status = QuotationStatus::Rejected;
        $this->save();

        return $this;
    }

    /**
     * Effective display label (shows "Expired" when a pending quote is past valid_until).
     */
    public function displayStatusLabel(): string
    {
        return $this->isExpired() ? 'Expired' : $this->status->label();
    }

    public function displayBadgeClasses(): string
    {
        return $this->isExpired() ? 'bg-rose-100 text-rose-800' : $this->status->badgeClasses();
    }

    #[Scope]
    protected function active(Builder $query): void
    {
        $query->where('status', QuotationStatus::Pending->value)
            ->whereDate('valid_until', '>=', today());
    }

    #[Scope]
    protected function withStatus(Builder $query, ?QuotationStatus $status): void
    {
        $query->when($status, fn (Builder $q) => $q->where('status', $status->value));
    }

    /**
     * @param  array<int, array<string, mixed>>  $items
     */
    private function syncItems(array $items): void
    {
        $this->items()->delete();

        foreach ($items as $item) {
            $this->items()->create([
                'type' => $item['type'],
                'description' => $item['description'],
                'quantity' => $item['quantity'],
                'unit_price' => $item['unit_price'],
            ]);
        }
    }
}
