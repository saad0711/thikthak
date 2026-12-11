<?php

namespace App\Enums;

/**
 * F8: Pending → Paid → Refunded.
 *
 * An online attempt that the gateway turns down ends as Failed, and one the
 * customer abandons (or replaces with another method) ends as Cancelled; the
 * customer can then start a new payment.
 */
enum PaymentStatus: string
{
    case Pending = 'pending';
    case Paid = 'paid';
    case Failed = 'failed';
    case Cancelled = 'cancelled';
    case Refunded = 'refunded';

    public function label(): string
    {
        return ucfirst($this->value);
    }

    public function badgeClasses(): string
    {
        return match ($this) {
            self::Pending => 'bg-amber-100 text-amber-800',
            self::Paid => 'bg-emerald-100 text-emerald-800',
            self::Failed => 'bg-rose-100 text-rose-800',
            self::Cancelled => 'bg-stone-200 text-stone-700',
            self::Refunded => 'bg-violet-100 text-violet-800',
        };
    }
}
