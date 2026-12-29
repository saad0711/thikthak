<?php

namespace App\Models\Concerns;

use App\Enums\BookingStatus;
use App\Enums\DisputeStatus;
use App\Exceptions\DisputeNotAllowed;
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

    /**
     * There is nothing to complain about until the job's time has come, the
     * provider has set off, or the booking has ended.
     */
    public function disputesHaveStarted(): bool
    {
        return $this->status === BookingStatus::Completed
            || $this->status === BookingStatus::Cancelled
            || $this->isUnderway()
            || ($this->scheduled_start !== null && $this->scheduled_start->isPast());
    }

    /**
     * Why this user can't raise a dispute now, or null if they can. Business
     * rules: the booking's customer or provider only, from the job's time until
     * the window closes, one open dispute per booking, and once per person.
     */
    public function disputeProblemFor(User $user): ?DisputeNotAllowed
    {
        $isParticipant = (int) $this->customer_id === (int) $user->id
            || (int) $this->providerProfile?->user_id === (int) $user->id;

        return match (true) {
            ! $isParticipant => DisputeNotAllowed::notParticipant(),
            ! $this->disputesHaveStarted() => DisputeNotAllowed::tooEarly(),
            ! $this->isWithinDisputeWindow() => DisputeNotAllowed::outsideWindow((int) config('thikthak.disputes.window_days', 7)),
            $this->hasOpenDispute() => DisputeNotAllowed::alreadyOpen(),
            $this->disputes()->where('raised_by', $user->id)->exists() => DisputeNotAllowed::alreadyDecided(),
            default => null,
        };
    }

    public function canRaiseDisputeBy(User $user): bool
    {
        return $this->disputeProblemFor($user) === null;
    }
}
