<?php

namespace App\Models\Concerns;

use App\Enums\BookingStatus;
use App\Enums\PaymentStatus;
use App\Models\Review;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * F10 Ratings & Reviews, added to the shared Booking model.
 */
trait HasReview
{
    /**
     * @return HasOne<Review, $this>
     */
    public function review(): HasOne
    {
        return $this->hasOne(Review::class);
    }

    /**
     * Business rule: one review per booking, only once the job is completed,
     * confirmed (by the customer or automatically after 24 hours) and paid.
     */
    public function canBeReviewed(): bool
    {
        return $this->status === BookingStatus::Completed
            && $this->customer_confirmed_at !== null
            && $this->settledPayment()?->status === PaymentStatus::Paid
            && ! $this->review()->exists();
    }
}
