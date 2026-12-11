<?php

namespace App\Models;

use App\Enums\DispatchOfferStatus;
use App\Enums\ServiceRequestMode;
use App\Enums\ServiceRequestStatus;
use App\Exceptions\InvalidStatusTransition;
use App\Support\Money;
use Database\Factories\ServiceRequestFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * F4: a job a customer posts so providers can quote on it.
 *
 * The status rules live here, in transitionTo(), so the controller, the expiry
 * command and later features (F5 quoting, F15 tracking) can't put a request
 * into an impossible state.
 */
#[Fillable(['service_id', 'title', 'description', 'budget_min', 'budget_max', 'deadline', 'area_name'])]
class ServiceRequest extends Model
{
    /** @use HasFactory<ServiceRequestFactory> */
    use HasFactory;

    /**
     * New requests start as Open.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'status' => 'open',
        'request_mode' => 'quote',
    ];

    protected function casts(): array
    {
        return [
            'budget_min' => 'decimal:2',
            'budget_max' => 'decimal:2',
            'deadline' => 'date',
            'latitude' => 'decimal:7',
            'longitude' => 'decimal:7',
            'status' => ServiceRequestStatus::class,
            'request_mode' => ServiceRequestMode::class,
            'cancelled_at' => 'datetime',
        ];
    }

    /**
     * Whenever the area changes, store that area's coordinates for distance-based features.
     */
    protected static function booted(): void
    {
        static::saving(function (self $request) {
            if ($request->isDirty('area_name')) {
                [$request->latitude, $request->longitude] = config("thikthak.areas.{$request->area_name}", [null, null]);
            }
        });
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'customer_id');
    }

    /**
     * @return BelongsTo<Service, $this>
     */
    public function service(): BelongsTo
    {
        return $this->belongsTo(Service::class);
    }

    /**
     * Photos in upload order. (Order is applied when loading, not here, so that
     * count() and max() on this relation stay valid SQL on MariaDB.)
     *
     * @return HasMany<ServiceRequestPhoto, $this>
     */
    public function photos(): HasMany
    {
        return $this->hasMany(ServiceRequestPhoto::class);
    }

    /**
     * F3: each provider's first response to this request, used for response time.
     *
     * @return HasMany<ServiceRequestProviderResponse, $this>
     */
    public function providerResponses(): HasMany
    {
        return $this->hasMany(ServiceRequestProviderResponse::class);
    }

    /**
     * Quotations submitted by providers in response to this request (F5).
     *
     * @return HasMany<Quotation, $this>
     */
    public function quotations(): HasMany
    {
        return $this->hasMany(Quotation::class);
    }

    /**
     * The resulting booking, at most one: from an accepted quotation (F5), a
     * slot booked directly (F7) or an accepted instant offer (F6).
     *
     * @return HasOne<Booking, $this>
     */
    public function booking(): HasOne
    {
        return $this->hasOne(Booking::class);
    }

    /**
     * Offers of this instant job sent to providers, in batches (F6).
     *
     * @return HasMany<DispatchOffer, $this>
     */
    public function dispatchOffers(): HasMany
    {
        return $this->hasMany(DispatchOffer::class);
    }

    /**
     * Booked straight into a provider's slot (F7), rather than posted for quotes.
     */
    public function isDirect(): bool
    {
        return $this->request_mode === ServiceRequestMode::Direct;
    }

    /**
     * An urgent job sent to nearby online providers (F6).
     */
    public function isInstant(): bool
    {
        return $this->request_mode === ServiceRequestMode::Instant;
    }

    /**
     * Business rule: new/revised quotes are accepted while Open or Quoted and not overdue.
     */
    public function canAcceptQuotes(): bool
    {
        return $this->canBeCancelled()
            && ($this->deadline === null || $this->deadline->gte(today()));
    }

    /**
     * Haversine distance in km between this request and the provider's area,
     * falling back to case-insensitive area name comparison when coordinates are absent.
     */
    public function isWithinProviderArea(ProviderProfile $profile): bool
    {
        if (filled($profile->area_name) && filled($this->area_name)) {
            $providerArea = mb_strtolower((string) $profile->area_name);
            $requestArea = mb_strtolower((string) $this->area_name);

            if ($providerArea === $requestArea || str_contains($providerArea, $requestArea) || str_contains($requestArea, $providerArea)) {
                return true;
            }
        }

        if (
            $profile->latitude !== null && $profile->longitude !== null && $profile->radius_km !== null
            && $this->latitude !== null && $this->longitude !== null
        ) {
            return $this->distanceKmTo((float) $profile->latitude, (float) $profile->longitude) <= (int) $profile->radius_km;
        }

        return false;
    }

    public function distanceKmTo(float $lat, float $lng): float
    {
        $earthRadiusKm = 6371.0;
        $dLat = deg2rad($lat - (float) $this->latitude);
        $dLon = deg2rad($lng - (float) $this->longitude);
        $a = sin($dLat / 2) ** 2
            + cos(deg2rad((float) $this->latitude)) * cos(deg2rad($lat)) * sin($dLon / 2) ** 2;

        return $earthRadiusKm * 2 * asin(min(1.0, sqrt($a)));
    }

    /**
     * Business rule: details can only change until the first quote arrives.
     */
    public function isEditable(): bool
    {
        return $this->status === ServiceRequestStatus::Open && $this->request_mode === ServiceRequestMode::Quote;
    }

    /**
     * Business rule: a request can be cancelled while it's Open or Quoted.
     */
    public function canBeCancelled(): bool
    {
        return in_array($this->status, [ServiceRequestStatus::Open, ServiceRequestStatus::Quoted], true);
    }

    /**
     * Move the request to a new status, or throw if that move isn't allowed.
     */
    public function transitionTo(ServiceRequestStatus $next): void
    {
        if (! $this->status->canMoveTo($next)) {
            throw InvalidStatusTransition::between($this->status, $next);
        }

        $this->status = $next;
        $this->save();
    }

    public function cancel(?string $reason = null): void
    {
        if (! $this->canBeCancelled()) {
            throw InvalidStatusTransition::between($this->status, ServiceRequestStatus::Cancelled);
        }

        $this->cancelled_at = now();
        $this->cancel_reason = filled($reason) ? $reason : null;
        $this->transitionTo(ServiceRequestStatus::Cancelled);

        // F6: providers still holding an offer for this job can no longer accept it.
        $this->dispatchOffers()
            ->where('status', DispatchOfferStatus::Pending->value)
            ->update(['status' => DispatchOfferStatus::Closed->value]);
    }

    public function budgetLabel(): string
    {
        return Money::range($this->budget_min, $this->budget_max);
    }

    #[Scope]
    protected function withStatus(Builder $query, ?ServiceRequestStatus $status): void
    {
        $query->when($status, fn (Builder $q) => $q->where('status', $status->value));
    }

    /**
     * Open or Quoted requests whose deadline day has already passed.
     */
    #[Scope]
    protected function overdue(Builder $query): void
    {
        $query->whereIn('status', [ServiceRequestStatus::Open->value, ServiceRequestStatus::Quoted->value])
            ->whereDate('deadline', '<', today());
    }

    /**
     * Open or Quoted requests that are still within their deadline (F5 job board).
     * Only requests posted for quotes: instant jobs (F6) go to providers as offers.
     */
    #[Scope]
    protected function acceptingQuotes(Builder $query): void
    {
        $query->where('request_mode', ServiceRequestMode::Quote->value)
            ->whereIn('status', [ServiceRequestStatus::Open->value, ServiceRequestStatus::Quoted->value])
            ->whereDate('deadline', '>=', today());
    }
}
