<?php

namespace App\Exceptions;

use DomainException;

/**
 * Thrown when a dispute action violates F19 business rules.
 */
class DisputeNotAllowed extends DomainException
{
    public static function notParticipant(): self
    {
        return new self('Only the customer or provider of this booking can raise a dispute.');
    }

    public static function outsideWindow(int $days): self
    {
        return new self("Disputes can only be raised within {$days} days of the booking.");
    }

    public static function tooEarly(): self
    {
        return new self('A dispute can be raised once the job\'s time has come, or after it is cancelled.');
    }

    public static function alreadyDecided(): self
    {
        return new self('Your dispute about this booking has already been decided.');
    }

    public static function alreadyOpen(): self
    {
        return new self('This booking already has an open dispute.');
    }

    public static function alreadyClosed(): self
    {
        return new self('This dispute has already been closed and cannot be modified.');
    }

    public static function evidenceLimitReached(int $max): self
    {
        return new self("At most {$max} evidence files can be attached to a single dispute.");
    }

    public static function noRefundablePayment(): self
    {
        return new self('This booking does not have a paid payment available to refund.');
    }

    public static function invalidRefundAmount(float $max): self
    {
        return new self(sprintf('Partial refund amount must be greater than 0 and less than BDT %.2f.', $max));
    }

    public static function invalidTransition(): self
    {
        return new self('This dispute cannot move to that status.');
    }
}
