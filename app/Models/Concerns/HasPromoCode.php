<?php

namespace App\Models\Concerns;

use App\Models\PromoRedemption;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * F9 Promo Codes, added to the shared Booking model.
 *
 * A code is applied at checkout: after the job is done and before the customer
 * pays (F8). The discount is stored on the booking, so payable() and the PDF
 * receipt already take it off the price.
 */
trait HasPromoCode
{
    /**
     * The promo code used on this booking, if any. One per booking.
     *
     * @return HasOne<PromoRedemption, $this>
     */
    public function promoRedemption(): HasOne
    {
        return $this->hasOne(PromoRedemption::class);
    }

    /**
     * Checkout is open (the job is done and not paid), no code is used yet,
     * and no payment is waiting (its amount was fixed when it started).
     */
    public function canApplyPromoCode(): bool
    {
        return $this->canBePaid()
            && (float) $this->discount === 0.0
            && $this->pendingPayment() === null
            && ! $this->promoRedemption()->exists();
    }
}
