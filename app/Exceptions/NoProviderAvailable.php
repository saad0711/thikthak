<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * F6: nobody online nearby offers the service right now.
 */
class NoProviderAvailable extends RuntimeException
{
    public static function for(string $service, string $area): self
    {
        return new self("No verified provider who offers {$service} is online near {$area} right now. Try booking a slot or posting the job for quotes.");
    }
}
