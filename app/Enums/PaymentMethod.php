<?php

namespace App\Enums;

/**
 * F8: how the customer pays. Cash needs the provider's confirmation.
 * PromoCode (F9) is recorded by the app when a code covers the whole price;
 * the customer can't choose it.
 */
enum PaymentMethod: string
{
    case Online = 'online';
    case Cash = 'cash';
    case PromoCode = 'promo_code';

    public function label(): string
    {
        return match ($this) {
            self::Online => 'Online',
            self::Cash => 'Cash',
            self::PromoCode => 'Promo code',
        };
    }
}
