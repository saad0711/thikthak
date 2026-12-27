<?php

namespace App\Enums;

/**
 * F20: what an admin can do to a user account, or (F10) to a review.
 *
 * Suspend: blocked until a date. Ban: blocked for good. Reinstate: lifts
 * either one. Hide, keep and restore are decisions about a review.
 */
enum ModerationActionType: string
{
    case Suspend = 'suspend';
    case Ban = 'ban';
    case Reinstate = 'reinstate';
    case HideReview = 'hide_review';
    case KeepReview = 'keep_review';
    case RestoreReview = 'restore_review';

    /** @return array<int, self> */
    public static function forUsers(): array
    {
        return [self::Suspend, self::Ban, self::Reinstate];
    }

    /** @return array<int, self> */
    public static function forReviews(): array
    {
        return [self::HideReview, self::KeepReview, self::RestoreReview];
    }

    public function label(): string
    {
        return match ($this) {
            self::Suspend => 'Suspended',
            self::Ban => 'Banned',
            self::Reinstate => 'Reinstated',
            self::HideReview => 'Review hidden',
            self::KeepReview => 'Review kept',
            self::RestoreReview => 'Review restored',
        };
    }

    public function badgeClasses(): string
    {
        return match ($this) {
            self::Suspend => 'bg-amber-100 text-amber-800',
            self::Ban, self::HideReview => 'bg-rose-100 text-rose-800',
            self::Reinstate, self::KeepReview, self::RestoreReview => 'bg-emerald-100 text-emerald-800',
        };
    }
}
