<?php

namespace App\Enums;

/**
 * F16: Draft → Pending → Approved → Paid, or Rejected before it is paid.
 */
enum PayoutStatus: string
{
    case Draft = 'draft';
    case Pending = 'pending';
    case Approved = 'approved';
    case Rejected = 'rejected';
    case Paid = 'paid';

    public function label(): string
    {
        return ucfirst($this->value);
    }

    public function badgeClasses(): string
    {
        return match ($this) {
            self::Draft => 'bg-stone-200 text-stone-700',
            self::Pending => 'bg-amber-100 text-amber-800',
            self::Approved => 'bg-sky-100 text-sky-800',
            self::Rejected => 'bg-rose-100 text-rose-800',
            self::Paid => 'bg-emerald-100 text-emerald-800',
        };
    }
}
