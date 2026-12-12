<?php

namespace Database\Factories;

use App\Enums\QuotationStatus;
use App\Models\ProviderProfile;
use App\Models\Quotation;
use App\Models\ServiceRequest;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Quotation>
 */
class QuotationFactory extends Factory
{
    public function definition(): array
    {
        return [
            'service_request_id' => ServiceRequest::factory(),
            'provider_profile_id' => ProviderProfile::factory(),
            'status' => QuotationStatus::Pending,
            'duration_hours' => 2.5,
            'valid_until' => today()->addDays(7),
            'notes' => fake()->sentence(),
            'submitted_at' => now(),
        ];
    }

    public function expired(): static
    {
        return $this->state(fn () => ['valid_until' => today()->subDay()]);
    }

    public function withdrawn(): static
    {
        return $this->state(fn () => ['status' => QuotationStatus::Withdrawn]);
    }
}
