<?php

namespace Database\Seeders;

use App\Enums\UserRole;
use App\Models\Service;
use App\Models\User;
use Illuminate\Database\Seeder;
use RuntimeException;

/**
 * F2/F7 demo data: a few more providers around Dhaka, so discovery has something
 * to sort by distance and customers have slots to book.
 * Every account uses the password "password". Run after CatalogSeeder.
 */
class DemoProvidersSeeder extends Seeder
{
    public function run(): void
    {
        // [name, email, phone, area name, pin, radius km, years, slot minutes, [service => price]]
        $providers = [
            ['Rahim Electric Works', 'provider2@thikthak.test', '01700000004', 'Dhanmondi, Dhaka', [23.7465, 90.3760], 6, 8, 60,
                ['Wiring repair' => 700, 'Ceiling fan installation' => 450, 'Switch and socket repair' => 250]],
            ['CoolBreeze AC Care', 'provider3@thikthak.test', '01700000005', 'Gulshan, Dhaka', [23.7940, 90.4140], 12, 5, 90,
                ['AC servicing' => 1100, 'AC repair' => 2000, 'AC gas refill' => 3200]],
            ['Sparkle Home Cleaning', 'provider4@thikthak.test', '01700000006', 'Mohammadpur, Dhaka', [23.7650, 90.3600], 8, 4, 120,
                ['Home deep cleaning' => 4500, 'Kitchen deep cleaning' => 2200, 'Bathroom deep cleaning' => 1200]],
            ['Uttara Plumbing Point', 'provider5@thikthak.test', '01700000007', 'Uttara, Dhaka', [23.8740, 90.3990], 7, 10, 60,
                ['Pipe leak repair' => 650, 'Tap and faucet installation' => 400, 'Water tank cleaning' => 1500]],
        ];

        foreach ($providers as [$name, $email, $phone, $area, $pin, $radius, $years, $slotMinutes, $prices]) {
            $user = User::where('email', $email)->first() ?? new User(['email' => $email]);
            $user->fill(['name' => $name, 'phone' => $phone, 'area' => explode(',', $area)[0], 'password' => 'password']);
            $user->role = UserRole::Provider;
            $user->is_active = true;
            $user->email_verified_at = now();
            $user->save();

            $profile = $user->providerProfile()->firstOrCreate();
            $profile->fill([
                'bio' => "{$name}: trusted local service in {$area} for {$years} years.",
                'years_experience' => $years,
                'area_name' => $area,
                'latitude' => $pin[0],
                'longitude' => $pin[1],
                'radius_km' => $radius,
                'slot_minutes' => $slotMinutes,
                // Demo stand-in for F17's NID approval, so F2 can list them.
                'verified_at' => $profile->verified_at ?? now(),
                // Online, so F6 instant jobs can reach them.
                'is_online' => true,
            ])->save();

            $services = Service::query()->whereIn('name', array_keys($prices))->pluck('id', 'name');
            if ($services->count() !== count($prices)) {
                throw new RuntimeException('Run CatalogSeeder first; some demo services are missing.');
            }
            $profile->services()->sync($services->mapWithKeys(fn (int $id, string $service) => [$id => ['price' => $prices[$service]]])->all());

            // Saturday to Thursday, 09:00 to 18:00 (Friday closed).
            foreach ([0, 1, 2, 3, 4, 6] as $dayOfWeek) {
                $profile->workingHours()->updateOrCreate(['day_of_week' => $dayOfWeek], ['start_time' => '09:00', 'end_time' => '18:00']);
            }
        }
    }
}
