<?php

namespace App\Enums;

/**
 * F16: where the provider's share of one payment stands.
 */
enum EarningState: string
{
    case Pending = 'pending';
    case Frozen = 'frozen';
    case Available = 'available';
    case Cash = 'cash';
    case Refunded = 'refunded';

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'On hold',
            self::Frozen => 'Frozen (dispute open)',
            self::Available => 'Available',
            self::Cash => 'Paid to you in cash',
            self::Refunded => 'Refunded',
        };
    }

    public function badgeClasses(): string
    {
        return match ($this) {
            self::Pending => 'bg-amber-100 text-amber-800',
            self::Frozen => 'bg-rose-100 text-rose-800',
            self::Available => 'bg-emerald-100 text-emerald-800',
            self::Cash => 'bg-sky-100 text-sky-800',
            self::Refunded => 'bg-violet-100 text-violet-800',
        };
    }
}
