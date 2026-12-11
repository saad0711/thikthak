<?php

namespace App\Models\Concerns;

use App\Models\DispatchOffer;
use App\Models\Payment;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * F6 and F8 on the shared ProviderProfile model: instant-job offers sent to
 * this provider, and the payments made to them.
 */
trait HasInstantJobs
{
    /**
     * @return HasMany<DispatchOffer, $this>
     */
    public function dispatchOffers(): HasMany
    {
        return $this->hasMany(DispatchOffer::class);
    }

    /**
     * @return HasMany<Payment, $this>
     */
    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    /**
     * Instant jobs waiting for this provider's answer right now.
     */
    public function liveOfferCount(): int
    {
        return $this->dispatchOffers()->live()->count();
    }
}
