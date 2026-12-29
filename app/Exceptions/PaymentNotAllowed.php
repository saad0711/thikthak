<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * F8: a payment action that the payment rules don't allow.
 */
class PaymentNotAllowed extends RuntimeException
{
    public static function bookingNotPayable(): self
    {
        return new self('This booking can\'t be paid now: pay once the provider has marked the job done, and only once.');
    }

    public static function notPending(): self
    {
        return new self('This payment is no longer waiting, so it can\'t be changed.');
    }

    public static function alreadyPaid(): self
    {
        return new self('This booking is already paid.');
    }

    public static function notFree(): self
    {
        return new self('This booking still has an amount to pay.');
    }

    public static function notRefundable(): self
    {
        return new self('Only a paid payment can be refunded.');
    }
}
