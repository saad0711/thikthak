<?php

namespace App\Exceptions;

use App\Support\Money;
use DomainException;

/**
 * F16: a payout action that the payout rules don't allow.
 */
class PayoutNotAllowed extends DomainException
{
    public static function belowMinimum(): self
    {
        return new self('The smallest payout is '.Money::bdt(config('thikthak.payouts.minimum')).'.');
    }

    public static function notEnough(float $available): self
    {
        return new self('You can withdraw at most '.Money::bdt(max(0, $available)).' now.');
    }

    public static function alreadyHandled(): self
    {
        return new self('This payout request has already been handled.');
    }

    public static function notCovered(): self
    {
        return new self('The provider\'s balance no longer covers this payout, because a payment was refunded or disputed since. Reject it instead.');
    }
}
