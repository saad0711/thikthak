<?php

namespace Tests\Concerns;

use App\Models\ProviderProfile;
use App\Models\Service;
use App\Models\User;

/**
 * Builds providers with a service area, services and working hours for the F2 and F7 tests.
 */
trait MakesProviders
{
    /**
     * @param  array<int, array{0: Service, 1: int|float}>  $services  [service, price] pairs
     */
    protected function makeProvider(
        string $name,
        float $latitude,
        float $longitude,
        int $radiusKm,
        array $services = [],
        bool $active = true,
        int $slotMinutes = 60,
        bool $withHours = true,
        bool $verified = true,
    ): ProviderProfile {
        $user = User::factory()->provider()->create(['name' => $name, 'is_active' => $active]);

        $profile = $user->providerProfile;
        $profile->update([
            'area_name' => $name.' base',
            'latitude' => $latitude,
            'longitude' => $longitude,
            'radius_km' => $radiusKm,
            'slot_minutes' => $slotMinutes,
            'verified_at' => $verified ? now() : null,
        ]);

        foreach ($services as [$service, $price]) {
            $profile->services()->attach($service, ['price' => $price]);
        }

        if ($withHours) {
            // Every day, 09:00 to 17:00.
            foreach (range(0, 6) as $dayOfWeek) {
                $profile->workingHours()->create(['day_of_week' => $dayOfWeek, 'start_time' => '09:00', 'end_time' => '17:00']);
            }
        }

        return $profile->fresh();
    }
}
