<?php

namespace App\Enums;

/**
 * How a service request reaches a provider.
 *
 * Quote:  posted for providers to quote on (F4, F5).
 * Direct: booked straight into one provider's free slot (F7).
 * F6 Instant Booking will add its own case.
 */
enum ServiceRequestMode: string
{
    case Quote = 'quote';
    case Direct = 'direct';

    public function label(): string
    {
        return match ($this) {
            self::Quote => 'Posted for quotes',
            self::Direct => 'Booked directly',
        };
    }
}
