<?php

namespace App\Models\Concerns;

use App\Enums\DispatchOfferStatus;

/**
 * F18 Smart Matching & Dispatch Engine derived metrics on ProviderProfile:
 * acceptance rate (from DispatchOffer) and current active workload (from Booking).
 */
trait HasMatchingMetrics
{
    /**
     * Percentage (0–100) of answered/expired dispatch offers that this provider accepted.
     * New providers with no decided offers start at 100.0 so they are not penalized.
     */
    public function acceptanceRate(): float
    {
        $decidedStatuses = [
            DispatchOfferStatus::Accepted->value,
            DispatchOfferStatus::Declined->value,
            DispatchOfferStatus::Expired->value,
        ];

        $offers = $this->relationLoaded('dispatchOffers')
            ? $this->dispatchOffers->whereIn('status', [
                DispatchOfferStatus::Accepted,
                DispatchOfferStatus::Declined,
                DispatchOfferStatus::Expired,
            ])
            : $this->dispatchOffers()->whereIn('status', $decidedStatuses)->get(['status']);

        $total = $offers->count();

        if ($total === 0) {
            return 100.0;
        }

        $accepted = $offers->where('status', DispatchOfferStatus::Accepted)->count();

        return round(100 * $accepted / $total, 1);
    }

    /**
     * Number of active bookings currently assigned to this provider.
     */
    public function currentWorkload(): int
    {
        if (isset($this->attributes['active_bookings_count'])) {
            return (int) $this->attributes['active_bookings_count'];
        }

        return $this->bookings()->active()->count();
    }
}
