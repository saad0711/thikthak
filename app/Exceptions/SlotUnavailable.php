<?php

namespace App\Exceptions;

use DateTimeInterface;
use RuntimeException;

/**
 * Thrown when someone tries to book or move into a slot that isn't free (F7).
 */
class SlotUnavailable extends RuntimeException
{
    public static function at(DateTimeInterface $start): self
    {
        return new self('The '.$start->format('g:i a').' slot on '.$start->format('l, j F').' is no longer free. Please pick another time.');
    }
}
