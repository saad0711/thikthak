<?php

namespace App\Enums;

/**
 * Booking status values created upon quote acceptance (F5 / F7 / F15).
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
