<?php

namespace App\Enums;

/**
 * F8: how the customer pays. Cash needs the provider's confirmation.
 */
enum PaymentMethod: string
{
    case Online = 'online';
    case Cash = 'cash';

    public function label(): string
    {
        return match ($this) {
            self::Online => 'Online',
            self::Cash => 'Cash',
        };
    }
}
