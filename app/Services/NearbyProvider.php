<?php

namespace App\Services;

use App\Models\ProviderProfile;
use App\Support\GeoDistance;

/**
 * One discovery result (F2): a provider and their calculated distance from the customer.
 */
final readonly class NearbyProvider
{
    public function __construct(
        public ProviderProfile $profile,
        public float $distanceKm,
    ) {}

    public function distanceLabel(): string
    {
        return GeoDistance::label($this->distanceKm);
    }
}
