<?php

namespace App\Enums;

/**
 * F6: what happened to one instant-job offer sent to one provider.
 *
 * Pending → Accepted (this provider won the job), Declined (the provider said
 * no), Expired (time ran out) or Closed (someone else won it, or the customer
 * cancelled the job).
 */
enum DispatchOfferStatus: string
{
    case Pending = 'pending';
    case Accepted = 'accepted';
    case Declined = 'declined';
    case Expired = 'expired';
    case Closed = 'closed';

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'Waiting',
            self::Accepted => 'Accepted',
            self::Declined => 'Declined',
            self::Expired => 'Expired',
            self::Closed => 'Taken by someone else',
        };
    }

    public function badgeClasses(): string
    {
        return match ($this) {
            self::Pending => 'bg-amber-100 text-amber-800',
            self::Accepted => 'bg-emerald-100 text-emerald-800',
            self::Declined, self::Closed => 'bg-stone-200 text-stone-700',
            self::Expired => 'bg-rose-100 text-rose-800',
        };
    }
}
