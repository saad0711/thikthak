<?php

namespace App\Enums;

/**
 * How a service request reaches a provider.
 *
 * Quote:   posted for providers to quote on (F4, F5).
 * Direct:  booked straight into one provider's free slot (F7).
 * Instant: an urgent job sent to nearby online providers; the first to accept gets it (F6).
 */
enum ServiceRequestMode: string
{
    case Quote = 'quote';
    case Direct = 'direct';
    case Instant = 'instant';

    public function label(): string
    {
        return match ($this) {
            self::Quote => 'Posted for quotes',
            self::Direct => 'Booked directly',
            self::Instant => 'Instant booking',
        };
    }
}
