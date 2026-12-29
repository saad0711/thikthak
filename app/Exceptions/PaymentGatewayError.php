<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * F8: the payment gateway couldn't start a checkout.
 */
class PaymentGatewayError extends RuntimeException
{
    public static function because(string $reason): self
    {
        return new self('The payment gateway couldn\'t start the payment ('.$reason.'). Please try again or pay in cash.');
    }
}
