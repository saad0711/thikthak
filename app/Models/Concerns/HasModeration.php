<?php

namespace App\Models\Concerns;

use App\Enums\ModerationActionType;
use App\Enums\UserRole;
use App\Exceptions\ModerationNotAllowed;
use App\Models\Booking;
use App\Models\ModerationAction;
use App\Models\User;
use App\Services\NotificationDispatcher;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

/**
 * F20 User Moderation on the User model.
 *
 * As the target: whether the account is suspended or banned, and the message
 * shown at login. As an admin: moderateUser(), the class diagram's
 * Administrator.moderateUser(user, action, reason).
 */
trait HasModeration
{
    public function initializeHasModeration(): void
    {
        $this->mergeCasts([
            'suspended_until' => 'datetime',
            'banned_at' => 'datetime',
        ]);
    }

    /**
     * Moderation actions taken on this user, newest first.
     *
     * @return HasMany<ModerationAction, $this>
     */
    public function moderationActions(): HasMany
    {
        return $this->hasMany(ModerationAction::class, 'user_id')->latest()->latest('id');
    }

    public function isBanned(): bool
    {
        return $this->banned_at !== null;
    }

    /**
     * Business rule: suspended (or banned) users can't log in or receive jobs.
     * A suspension ends by itself once its date has passed.
     */
    public function isSuspended(): bool
    {
        return $this->isBanned() || ($this->suspended_until !== null && $this->suspended_until->isFuture());
    }

    /**
     * Why this account can't use ThikThak right now, or null if it can.
     */
    public function accessBlockedMessage(): ?string
    {
        if ($this->isBanned()) {
            return 'This account has been banned. Reason: '.$this->moderation_reason;
        }

        if ($this->isSuspended()) {
            return 'This account is suspended until '.$this->suspended_until->format('j F Y, g:i a').'. Reason: '.$this->moderation_reason;
        }

        if (! $this->is_active) {
            return 'This account has been deactivated.';
        }

        return null;
    }

    public function accountStatusLabel(): string
    {
        return match (true) {
            $this->isBanned() => 'Banned',
            $this->isSuspended() => 'Suspended until '.$this->suspended_until->format('j M Y'),
            ! $this->is_active => 'Deactivated',
            default => 'Active',
        };
    }

    public function accountStatusClasses(): string
    {
        return match (true) {
            $this->isBanned() => 'bg-rose-100 text-rose-800',
            $this->isSuspended() => 'bg-amber-100 text-amber-800',
            ! $this->is_active => 'bg-stone-200 text-stone-700',
            default => 'bg-emerald-100 text-emerald-800',
        };
    }

    /**
     * Class diagram: Administrator.moderateUser(user, action, reason).
     *
     * Business rule: every action is logged with the admin and a timestamp.
     * A suspended or banned provider is also taken offline, so they stop
     * receiving instant jobs (F6). Banning a provider also cancels their jobs
     * that haven't started, and tells those customers.
     */
    public function moderateUser(User $target, ModerationActionType $action, string $reason, ?int $days = null): ModerationAction
    {
        if (! $this->isAdmin()) {
            throw ModerationNotAllowed::notAdmin();
        }

        if ($target->isAdmin()) {
            throw ModerationNotAllowed::adminTarget();
        }

        if ($action === ModerationActionType::Reinstate && ! $target->isSuspended()) {
            throw ModerationNotAllowed::nothingToLift();
        }

        if ($action !== ModerationActionType::Reinstate && $target->isBanned()) {
            throw ModerationNotAllowed::alreadyBanned();
        }

        $cancelled = [];

        $log = DB::transaction(function () use ($target, $action, $reason, $days, &$cancelled) {
            $until = $action === ModerationActionType::Suspend ? now()->addDays(max(1, (int) $days)) : null;

            $target->forceFill(match ($action) {
                ModerationActionType::Suspend => ['suspended_until' => $until, 'banned_at' => null, 'moderation_reason' => $reason],
                ModerationActionType::Ban => ['suspended_until' => null, 'banned_at' => now(), 'moderation_reason' => $reason],
                ModerationActionType::Reinstate => ['suspended_until' => null, 'banned_at' => null, 'moderation_reason' => null],
            })->save();

            if ($action !== ModerationActionType::Reinstate && $target->isProvider()) {
                $target->providerProfile?->update(['is_online' => false]);
            }

            if ($action === ModerationActionType::Ban && $target->isProvider()) {
                $cancelled = $this->cancelJobsOf($target);
            }

            $log = new ModerationAction(['action' => $action, 'reason' => $reason, 'suspended_until' => $until]);
            $log->admin()->associate($this);
            $log->target()->associate($target);
            $log->save();

            return $log;
        });

        foreach ($cancelled as $booking) {
            app(NotificationDispatcher::class)->send(
                $booking->customer,
                'booking.cancelled',
                'Your '.$booking->serviceRequest->service->name.' booking with '.$target->name.' was cancelled because they are no longer on ThikThak. You can book another provider.',
                route('bookings.show', $booking, false),
            );
        }

        return $log;
    }

    /**
     * Cancel a provider's jobs that haven't started yet.
     *
     * @return array<int, Booking>
     */
    private function cancelJobsOf(User $provider): array
    {
        $bookings = $provider->providerProfile?->bookings()->active()
            ->with(['customer', 'serviceRequest.service'])->lockForUpdate()->get()
            ->filter(fn (Booking $booking) => $booking->canBeCancelledBy(UserRole::Admin))
            ->each(fn (Booking $booking) => $booking->cancel(UserRole::Admin, 'The provider is no longer on ThikThak.'));

        return $bookings?->values()->all() ?? [];
    }

    /**
     * Accounts that are neither banned nor inside a suspension.
     */
    #[Scope]
    protected function notSuspended(Builder $query): void
    {
        $query->whereNull('banned_at')
            ->where(fn (Builder $q) => $q->whereNull('suspended_until')->orWhere('suspended_until', '<=', now()));
    }

    #[Scope]
    protected function suspended(Builder $query): void
    {
        $query->where(fn (Builder $q) => $q->whereNotNull('banned_at')->orWhere('suspended_until', '>', now()));
    }
}
