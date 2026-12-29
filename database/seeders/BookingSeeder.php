<?php

namespace Database\Seeders;

use App\Enums\BookingStatus;
use App\Enums\ServiceRequestMode;
use App\Enums\ServiceRequestStatus;
use App\Enums\UserRole;
use App\Models\Booking;
use App\Models\Service;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;

/**
 * F7 demo data for customer@thikthak.test: one upcoming booking, one past
 * booking (to try "book again") and one late cancellation by the provider.
 * Run after UserSeeder, CatalogSeeder, AvailabilitySeeder and ProviderProfileSeeder.
 */
class BookingSeeder extends Seeder
{
    public function run(): void
    {
        $customer = User::where('email', 'customer@thikthak.test')->first();
        $provider = User::where('email', 'provider@thikthak.test')->first()?->providerProfile;
        $service = Service::where('name', 'Pipe leak repair')->first();

        if (! $customer || ! $provider || ! $service || $provider->bookings()->exists()) {
            return;
        }

        // The next working day at least three days away (the demo provider is closed on Fridays).
        $upcoming = CarbonImmutable::today()->addDays(3);
        while ($upcoming->isFriday() || $provider->isDayOff($upcoming)) {
            $upcoming = $upcoming->addDay();
        }

        $this->booking($customer, $provider, $service, $upcoming->setTime(10, 0), 'The pipe under the kitchen sink drips all night.');
        $this->booking($customer, $provider, $service, CarbonImmutable::today()->subDays(6)->setTime(11, 0), 'The bathroom tap was leaking. Fixed, thanks!');

        $cancelled = $this->booking($customer, $provider, $service, CarbonImmutable::today()->subDays(2)->setTime(15, 0), 'Water seeping from the wall pipe.');
        $cancelled->forceFill([
            'status' => BookingStatus::Cancelled,
            'cancelled_at' => $cancelled->scheduled_start->copy()->subHours(3),
            'cancelled_by' => UserRole::Provider,
            'cancel_reason' => 'Sorry, I was stuck at another job.',
            'is_late_cancellation' => true,
        ])->save();
        $cancelled->serviceRequest->forceFill(['status' => ServiceRequestStatus::Cancelled, 'cancelled_at' => $cancelled->cancelled_at])->save();
    }

    private function booking(User $customer, $provider, Service $service, CarbonImmutable $start, string $description): Booking
    {
        $price = $provider->priceFor($service) ?? 900;

        $serviceRequest = $customer->serviceRequests()->make([
            'service_id' => $service->id,
            'title' => $service->name.' with '.$provider->user->name,
            'description' => $description,
            'budget_min' => $price,
            'budget_max' => $price,
            'deadline' => $start->toDateString(),
            'area_name' => 'Mirpur',
        ]);
        $serviceRequest->request_mode = ServiceRequestMode::Direct;
        $serviceRequest->status = ServiceRequestStatus::Assigned;
        $serviceRequest->save();

        $booking = new Booking([
            'scheduled_start' => $start,
            'scheduled_end' => $start->addMinutes($provider->slot_minutes),
            'agreed_price' => $price,
        ]);
        $booking->serviceRequest()->associate($serviceRequest);
        $booking->customer()->associate($customer);
        $booking->providerProfile()->associate($provider);
        $booking->save();

        return $booking;
    }
}
