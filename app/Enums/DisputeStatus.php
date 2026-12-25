<?php

namespace App\Enums;

/**
 * Lifecycle of a dispute ticket (F19):
 * Open → Under Review → Resolved / Rejected.
 */
enum DisputeStatus: string
{
    case Open = 'open';
    case UnderReview = 'under_review';
    case Resolved = 'resolved';
    case Rejected = 'rejected';

    public function label(): string
    {
        return match ($this) {
            self::Open => 'Open',
            self::UnderReview => 'Under review',
            self::Resolved => 'Resolved',
            self::Rejected => 'Rejected',
        };
    }

    public function badgeClasses(): string
    {
        return match ($this) {
            self::Open => 'bg-amber-100 text-amber-800',
            self::UnderReview => 'bg-sky-100 text-sky-800',
            self::Resolved => 'bg-emerald-100 text-emerald-800',
            self::Rejected => 'bg-stone-200 text-stone-700',
        };
    }

    public function isActive(): bool
    {
        return in_array($this, [self::Open, self::UnderReview], true);
    }

    /**
     * @return list<string>
     */
    public static function activeValues(): array
    {
        return [self::Open->value, self::UnderReview->value];
    }

    /**
     * @return list<self>
     */
    public function allowedNext(): array
    {
        return match ($this) {
            self::Open => [self::UnderReview, self::Resolved, self::Rejected],
            self::UnderReview => [self::Resolved, self::Rejected],
            self::Resolved, self::Rejected => [],
        };
    }

    public function canMoveTo(self $next): bool
    {
        return in_array($next, $this->allowedNext(), true);
    }
}
