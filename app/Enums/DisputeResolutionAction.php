<?php

namespace App\Enums;

/**
 * Admin resolution outcomes for a dispute ticket (F19).
 */
enum DisputeResolutionAction: string
{
    case FullRefund = 'full_refund';
    case PartialRefund = 'partial_refund';
    case Warning = 'warning';
    case Suspension = 'suspension';
    case Rejected = 'rejected';

    public function label(): string
    {
        return match ($this) {
            self::FullRefund => 'Full refund',
            self::PartialRefund => 'Partial refund',
            self::Warning => 'Formal warning',
            self::Suspension => 'Account suspension',
            self::Rejected => 'Dispute rejected',
        };
    }

    public function badgeClasses(): string
    {
        return match ($this) {
            self::FullRefund, self::PartialRefund => 'bg-teal-100 text-teal-800',
            self::Warning => 'bg-amber-100 text-amber-800',
            self::Suspension => 'bg-rose-100 text-rose-800',
            self::Rejected => 'bg-stone-200 text-stone-700',
        };
    }
}
