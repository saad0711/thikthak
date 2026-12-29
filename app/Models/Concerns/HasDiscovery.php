<?php

namespace App\Models\Concerns;

use App\Enums\UserRole;
use App\Support\GeoDistance;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;

/**
 * F2 Location-Based Provider Discovery, added to the shared ProviderProfile model.
 *
 * Distances use the provider's map pin and radius from F13. They are always
 * calculated (Haversine), never typed in.
 */
trait HasDiscovery
{
    /**
     * Business rule: only verified, active providers with a service area can be found.
     * Suspended or banned providers (F20) can't be found, booked or sent instant jobs.
     *
     * The verified() scope and isVerified() come from F17's HasVerification trait;
     * `verified_at` is set when an admin approves the provider's NID.
     */
    #[Scope]
    protected function discoverable(Builder $query): void
    {
        $query->whereNotNull('latitude')
            ->whereNotNull('longitude')
            ->whereNotNull('radius_km')
            ->verified()
            ->whereHas('user', fn (Builder $user) => $user
                ->where('role', UserRole::Provider->value)
                ->where('is_active', true)
                ->notSuspended());
    }

    /**
     * A quick first pass in SQL: keep providers whose radius could reach the point,
     * using a box around their pin. The exact Haversine check then runs in PHP.
     *
     * One degree of latitude is about 111 km; a degree of longitude shrinks by
     * cos(latitude). The 0.9 factor makes the box slightly bigger, never smaller.
     */
    #[Scope]
    protected function reaching(Builder $query, float $latitude, float $longitude): void
    {
        $kmPerDegreeLatitude = 111.0 * 0.9;
        $kmPerDegreeLongitude = 111.0 * cos(deg2rad($latitude)) * 0.9;

        $query->whereRaw('ABS(latitude - ?) * ? <= radius_km', [$latitude, $kmPerDegreeLatitude])
            ->whereRaw('ABS(longitude - ?) * ? <= radius_km', [$longitude, $kmPerDegreeLongitude]);
    }

    /**
     * Kilometres from the provider's pin to a point, or null if they have no pin yet.
     */
    public function distanceTo(float $latitude, float $longitude): ?float
    {
        if ($this->latitude === null || $this->longitude === null) {
            return null;
        }

        return GeoDistance::km((float) $this->latitude, (float) $this->longitude, $latitude, $longitude);
    }

    /**
     * Business rule: the provider only serves points inside their radius.
     */
    public function covers(float $latitude, float $longitude): bool
    {
        $distance = $this->distanceTo($latitude, $longitude);

        return $distance !== null && $this->radius_km !== null && $distance <= $this->radius_km;
    }

    /**
     * The same rule as the discoverable() scope, for one provider already loaded.
     */
    public function isDiscoverable(): bool
    {
        return $this->hasServiceArea()
            && $this->isVerified()
            && $this->user?->isProvider()
            && $this->user->is_active
            && ! $this->user->isSuspended();
    }

    /**
     * A rounded pin for public maps (about 1 km), so the exact location stays private.
     *
     * @return array{0: float, 1: float}|null
     */
    public function approximateLocation(): ?array
    {
        if ($this->latitude === null || $this->longitude === null) {
            return null;
        }

        $decimals = (int) config('thikthak.discovery.map_pin_decimals');

        return [round((float) $this->latitude, $decimals), round((float) $this->longitude, $decimals)];
    }
}
