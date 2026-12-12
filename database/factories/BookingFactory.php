<?php

namespace Database\Factories;

use App\Enums\BookingStatus;
use App\Enums\ServiceRequestMode;
use App\Enums\ServiceRequestStatus;
use App\Enums\UserRole;
use App\Models\Booking;
use App\Models\ProviderProfile;
use App\Models\ServiceRequest;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Booking>
 */
class BookingFactory extends Factory
{
    /**
     * A confirmed one-hour booking at 10:00 three days from now.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $start = CarbonImmutable::today()->addDays(3)->setTime(10, 0);

        return [
            'service_request_id' => ServiceRequest::factory()->state([
                'status' => ServiceRequestStatus::Assigned,
                'request_mode' => ServiceRequestMode::Direct,
            ]),
            'customer_id' => fn (array $attributes) => ServiceRequest::find($attributes['service_request_id'])->customer_id,
            'provider_profile_id' => ProviderProfile::factory(),
            'scheduled_start' => $start,
            'scheduled_end' => $start->addHour(),
            'agreed_price' => 800,
            'status' => BookingStatus::Confirmed,
        ];
    }

    public function at(CarbonInterface $start, int $minutes = 60): static
    {
        return $this->state(fn () => [
            'scheduled_start' => $start,
            'scheduled_end' => $start->copy()->addMinutes($minutes),
        ]);
    }

    /**
     * A booking from an accepted quote (F5) that has no time yet.
     */
    public function unscheduled(): static
    {
        return $this->state(fn () => [
            'scheduled_start' => null,
            'scheduled_end' => null,
        ]);
    }

    public function cancelledBy(UserRole $role, bool $late = false): static
    {
        return $this->state(fn () => [
            'status' => BookingStatus::Cancelled,
            'cancelled_at' => now(),
            'cancelled_by' => $role,
            'is_late_cancellation' => $late,
        ]);
    }

    /**
     * F15: the provider has entered the customer's start code, so the job can be marked done.
     */
    public function inProgress(): static
    {
        return $this->state(fn () => ['status' => BookingStatus::InProgress]);
    }

    /**
     * F15: a finished job, optionally confirmed by the customer.
     */
    public function completed(bool $confirmed = false): static
    {
        return $this->state(fn () => ['status' => BookingStatus::Completed])
            ->afterCreating(function ($booking) use ($confirmed) {
                $booking->forceFill([
                    'completed_at' => now(),
                    'customer_confirmed_at' => $confirmed ? now() : null,
                ])->save();
            });
    }
}
