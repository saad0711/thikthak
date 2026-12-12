<?php

namespace App\Services;

use App\Models\ProviderProfile;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * F2: find the providers whose service radius covers a customer's location,
 * nearest first.
 */
class ProviderDiscovery
{
    /**
     * @return Collection<int, NearbyProvider>
     */
    public function near(float $latitude, float $longitude, ?int $categoryId = null, ?int $serviceId = null): Collection
    {
        return ProviderProfile::query()
            ->discoverable()
            ->reaching($latitude, $longitude)
            ->when($serviceId, fn (Builder $query) => $query->whereHas(
                'services', fn (Builder $services) => $services->available()->whereKey($serviceId)))
            ->when($categoryId, fn (Builder $query) => $query->whereHas(
                'services', fn (Builder $services) => $services->available()->where('service_category_id', $categoryId)))
            ->with(['user', 'services' => fn ($services) => $services->available()->orderBy('name')])
            ->get()
            // The exact check: Haversine distance from the provider's pin, within their own radius.
            ->map(fn (ProviderProfile $profile) => new NearbyProvider($profile, $profile->distanceTo($latitude, $longitude)))
            ->filter(fn (NearbyProvider $result) => $result->distanceKm <= $result->profile->radius_km)
            ->sortBy([
                fn (NearbyProvider $a, NearbyProvider $b) => $a->distanceKm <=> $b->distanceKm,
                fn (NearbyProvider $a, NearbyProvider $b) => strcmp($a->profile->user->name, $b->profile->user->name),
            ])
            ->values();
    }
}
