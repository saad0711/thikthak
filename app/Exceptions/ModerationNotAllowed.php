<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * F20: a moderation action that the rules don't allow.
 */
class ModerationNotAllowed extends RuntimeException
{
    public static function notAdmin(): self
    {
        return new self('Only admins can moderate users.');
    }

    public static function adminTarget(): self
    {
        return new self('Admins can\'t be suspended or banned from here.');
    }

    public static function nothingToLift(): self
    {
        return new self('This account isn\'t suspended or banned.');
    }

    public static function reviewAlreadyHandled(): self
    {
        return new self('That can\'t be done to this review now. Another admin may have handled it already.');
    }

    public static function alreadyBanned(): self
    {
        return new self('This account is already banned. Reinstate it first to change that.');
    }
}
