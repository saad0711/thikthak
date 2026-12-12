<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * F6: a provider tried to accept an instant job they can no longer have.
 */
class OfferUnavailable extends RuntimeException
{
    public static function taken(): self
    {
        return new self('Another provider already accepted this job, or the customer cancelled it.');
    }

    public static function expired(): self
    {
        return new self('This offer has expired, so the job went to the next providers.');
    }

    public static function serviceDropped(): self
    {
        return new self('You no longer offer this service, so you can\'t accept the job.');
    }
}
