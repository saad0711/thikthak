<?php

namespace App\Models\Concerns;

use App\Enums\DisputeStatus;
use App\Models\Dispute;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * F19 Dispute & Complaint Resolution helpers on the Booking model:
 * 7-day dispute window, one-open-dispute-per-booking check, and payout freeze state.
 */
trait HasDisputes
{
    /** @return HasMany<Dispute, $this> */
    public function disputes(): HasMany
    {
        return $this->hasMany(Dispute::class)->latest('opened_at')->latest('id');
    }

    public function openDispute(): ?Dispute
    {
        if ($this->relationLoaded('disputes')) {
            return $this->disputes->first(fn (Dispute $dispute) => $dispute->isActive());
        }

        return $this->disputes()->whereIn('status', DisputeStatus::activeValues())->first();
    }

    /**
     * Business rule: at most one open dispute per booking.
     */
    public function hasOpenDispute(): bool
    {
        if ($this->relationLoaded('disputes')) {
            return $this->disputes->contains(fn (Dispute $dispute) => $dispute->isActive());
        }

        return $this->disputes()->whereIn('status', DisputeStatus::activeValues())->exists();
    }

    /**
     * Business rule: payout is frozen while a dispute is open (F19 → F16).
     */
    public function isPayoutFrozen(): bool
    {
        return $this->hasOpenDispute();
    }

    /**
     * Anchor date for the 7-day dispute window.
     */
    public function disputeReferenceDate(): CarbonInterface
    {
        return $this->completed_at
            ?? $this->cancelled_at
            ?? $this->scheduled_end
            ?? $this->scheduled_start
            ?? $this->created_at;
    }

    /**
     * Business rule: customer or provider can raise a complaint within 7 days.
     */
    public function isWithinDisputeWindow(): bool
    {
        $days = (int) config('thikthak.disputes.window_days', 7);

        return now()->lte($this->disputeReferenceDate()->copy()->addDays($days));
    }

    public function canRaiseDisputeBy(User $user): bool
    {
        $isParticipant = (int) $this->customer_id === (int) $user->id
            || (int) $this->providerProfile?->user_id === (int) $user->id;

        return $isParticipant && $this->isWithinDisputeWindow() && ! $this->hasOpenDispute();
    }
}
