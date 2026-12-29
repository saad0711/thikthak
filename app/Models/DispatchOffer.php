<?php

namespace App\Models;

use App\Enums\DispatchOfferStatus;
use App\Enums\ServiceRequestStatus;
use App\Exceptions\OfferUnavailable;
use App\Services\NotificationDispatcher;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Facades\DB;

/**
 * F6: an instant job offered to one provider. The first provider to accept
 * gets the job; App\Services\InstantDispatcher sends the offers in batches.
 */
#[Fillable(['provider_profile_id', 'matching_weights_id', 'attempt_number', 'rank', 'match_score', 'distance_km', 'sent_at', 'expires_at'])]
class DispatchOffer extends Model
{
    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'status' => 'pending',
    ];

    protected function casts(): array
    {
        return [
            'attempt_number' => 'integer',
            'rank' => 'integer',
            'match_score' => 'decimal:4',
            'distance_km' => 'decimal:2',
            'status' => DispatchOfferStatus::class,
            'sent_at' => 'datetime',
            'expires_at' => 'datetime',
            'responded_at' => 'datetime',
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

    /** @return BelongsTo<MatchingWeights, $this> */
    public function matchingWeights(): BelongsTo
    {
        return $this->belongsTo(MatchingWeights::class);
    }

    /**
     * The booking this offer became, once accepted.
     *
     * @return HasOne<Booking, $this>
     */
    public function booking(): HasOne
    {
        return $this->hasOne(Booking::class);
    }

    /**
     * Still waiting for this provider, and the time to answer hasn't run out.
     */
    public function isLive(): bool
    {
        return $this->status === DispatchOfferStatus::Pending && $this->expires_at->isFuture();
    }

    public function secondsLeft(): int
    {
        return max(0, (int) now()->diffInSeconds($this->expires_at, false));
    }

    /**
     * Business rule: only one provider can win the job.
     *
     * The service request row is locked first, so when two providers press
     * Accept at the same moment, the second waits until the first has
     * finished and then finds the request already Assigned.
     */
    public function accept(): Booking
    {
        return DB::transaction(function () {
            $request = ServiceRequest::query()->whereKey($this->service_request_id)->lockForUpdate()->firstOrFail();
            $offer = self::query()->whereKey($this->getKey())->lockForUpdate()->firstOrFail();

            if ($request->status !== ServiceRequestStatus::Open) {
                throw OfferUnavailable::taken();
            }

            if (! $offer->isLive()) {
                throw OfferUnavailable::expired();
            }

            // Lock the provider too (as BookingScheduler does), so two jobs accepted or
            // booked at the same moment can't both take the same time.
            $provider = ProviderProfile::query()->whereKey($offer->provider_profile_id)->lockForUpdate()->firstOrFail();
            $price = $provider->priceFor($request->service_id) ?? throw OfferUnavailable::serviceDropped();

            $start = CarbonImmutable::now()->addMinutes((int) config('thikthak.instant.arrival_minutes'))->startOfMinute();

            $end = $start->addMinutes($provider->slot_minutes);

            // Business rule (F7): no double booking.
            if ($provider->bookings()->active()->overlapping($start, $end)->exists()) {
                throw OfferUnavailable::busy();
            }

            $booking = new Booking([
                'scheduled_start' => $start,
                'scheduled_end' => $end,
                'agreed_price' => $price,
            ]);
            $booking->serviceRequest()->associate($request);
            $booking->customer()->associate($request->customer_id);
            $booking->providerProfile()->associate($provider);
            $booking->dispatch_offer_id = $offer->getKey();
            $booking->save();

            $offer->status = DispatchOfferStatus::Accepted;
            $offer->responded_at = now();
            $offer->save();

            // Everyone else who was offered this job loses it.
            $request->dispatchOffers()
                ->whereKeyNot($offer->getKey())
                ->where('status', DispatchOfferStatus::Pending->value)
                ->update(['status' => DispatchOfferStatus::Closed->value]);

            $request->budget_min = $price;
            $request->budget_max = $price;
            $request->transitionTo(ServiceRequestStatus::Assigned);

            $this->setRawAttributes($offer->getAttributes(), true);

            DB::afterCommit(fn () => app(NotificationDispatcher::class)->send(
                $request->customer,
                'booking.confirmed',
                "{$provider->user->name} accepted your urgent {$request->service->name} job and is due at {$start->format('g:i a')}.",
                route('bookings.show', $booking, false),
            ));

            return $booking;
        });
    }

    public function decline(): void
    {
        if ($this->status !== DispatchOfferStatus::Pending) {
            return;
        }

        $this->status = DispatchOfferStatus::Declined;
        $this->responded_at = now();
        $this->save();
    }

    /**
     * The provider is busy and can't take this job. Closed, not Declined, so it
     * doesn't lower their acceptance rate (F18).
     */
    public function release(): void
    {
        if ($this->status === DispatchOfferStatus::Pending) {
            $this->status = DispatchOfferStatus::Closed;
            $this->save();
        }
    }

    public function expire(): void
    {
        if ($this->status === DispatchOfferStatus::Pending && ! $this->expires_at->isFuture()) {
            $this->status = DispatchOfferStatus::Expired;
            $this->save();
        }
    }

    /**
     * Offers still waiting for an answer whose time hasn't run out.
     */
    #[Scope]
    protected function live(Builder $query): void
    {
        $query->where('status', DispatchOfferStatus::Pending->value)->where('expires_at', '>', now());
    }

    #[Scope]
    protected function pending(Builder $query): void
    {
        $query->where('status', DispatchOfferStatus::Pending->value);
    }
}
