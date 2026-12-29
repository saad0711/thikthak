<?php

namespace App\Enums;

/**
 * Status of a booking. F5 (accepted quote) and F7 (booked slot) create bookings
 * as Confirmed; F7 moves them to Rescheduled when the time changes.
 * F15 Job Status Tracking uses On the way → Arrived → In progress → Completed.
 */
enum BookingStatus: string
{
    case Confirmed = 'confirmed';
    case Rescheduled = 'rescheduled';
    case OnTheWay = 'on_the_way';
    case Arrived = 'arrived';
    case InProgress = 'in_progress';
    case Completed = 'completed';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Confirmed => 'Confirmed',
            self::Rescheduled => 'Rescheduled',
            self::OnTheWay => 'On the way',
            self::Arrived => 'Arrived',
            self::InProgress => 'In progress',
            self::Completed => 'Completed',
            self::Cancelled => 'Cancelled',
        };
    }

    /**
     * Active bookings hold their slot, so nobody else can book it (F7).
     */
    public function isActive(): bool
    {
        return ! in_array($this, [self::Completed, self::Cancelled], true);
    }

    /**
     * @return array<int, string>
     */
    public static function activeValues(): array
    {
        return array_values(array_map(
            fn (self $status) => $status->value,
            array_filter(self::cases(), fn (self $status) => $status->isActive()),
        ));
    }

    /**
     * Tailwind classes for the coloured status badge.
     */
    public function badgeClasses(): string
    {
        return match ($this) {
            self::Confirmed, self::Rescheduled => 'bg-teal-100 text-teal-800',
            self::OnTheWay, self::Arrived, self::InProgress => 'bg-violet-100 text-violet-800',
            self::Completed => 'bg-emerald-100 text-emerald-800',
            self::Cancelled => 'bg-stone-200 text-stone-700',
        };
    }
}
