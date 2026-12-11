<?php

namespace App\Enums;

/**
 * F20: what an admin can do to a user account.
 *
 * Suspend: blocked until a date. Ban: blocked for good. Reinstate: lifts
 * either one. F10 adds hiding reported reviews.
 */
enum ModerationActionType: string
{
    case Suspend = 'suspend';
    case Ban = 'ban';
    case Reinstate = 'reinstate';

    public function label(): string
    {
        return match ($this) {
            self::Suspend => 'Suspended',
            self::Ban => 'Banned',
            self::Reinstate => 'Reinstated',
        };
    }

    public function badgeClasses(): string
    {
        return match ($this) {
            self::Suspend => 'bg-amber-100 text-amber-800',
            self::Ban => 'bg-rose-100 text-rose-800',
            self::Reinstate => 'bg-emerald-100 text-emerald-800',
        };
    }
}
