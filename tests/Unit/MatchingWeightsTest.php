<?php

namespace Tests\Unit;

use App\Enums\DispatchOfferStatus;
use App\Enums\UserRole;
use App\Models\Booking;
use App\Models\MatchingWeights;
use App\Models\Service;
use App\Models\ServiceRequest;
use App\Models\ServiceRequestProviderResponse;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\MakesProviders;
use Tests\TestCase;

class MatchingWeightsTest extends TestCase
{
    use MakesProviders, RefreshDatabase;

    public function test_normalized_weights_always_sum_to_one(): void
    {
        $weights = MatchingWeights::create([
            'distance_weight' => 0.6,
            'rating_weight' => 0.6,
            'acceptance_weight' => 0.3,
            'response_weight' => 0.3,
            'reliability_weight' => 0.1,
            'workload_weight' => 0.1,
        ]);

        $normalized = $weights->normalizedWeights();
        $this->assertEqualsWithDelta(1.0, array_sum($normalized), 0.0001);
        $this->assertEqualsWithDelta(0.30, $normalized['distance'], 0.0001);
    }

    public function test_all_six_criteria_affect_score_and_breakdown_text(): void
    {
        $service = Service::factory()->create();
        $request = ServiceRequest::factory()->create([
            'service_id' => $service->id,
            'area_name' => 'Dhanmondi', // 23.7461, 90.3742
        ]);

        // Provider A: close (~0.2 km), fast response (30s), 100% acceptance & reliability, 0 workload
        $best = $this->makeProvider('Top Provider', 23.7465, 90.3760, 10, [[$service, 800]]);
        $best->update(['is_online' => true]);

        Booking::factory()->completed()->create([
            'provider_profile_id' => $best->id,
        ]);
        ServiceRequestProviderResponse::create([
            'service_request_id' => $request->id,
            'provider_profile_id' => $best->id,
            'made_available_at' => now()->subSeconds(30),
            'first_responded_at' => now(),
        ]);

        // Provider B: farther (~5.3 km), declined offer (0% acceptance), cancelled booking (0% reliability), 3 active bookings
        $weak = $this->makeProvider('Weak Provider', 23.7925, 90.4078, 10, [[$service, 800]]);
        $weak->update(['is_online' => true]);

        Booking::factory()->cancelledBy(UserRole::Provider)->create(['provider_profile_id' => $weak->id]);
        Booking::factory()->count(3)->create(['provider_profile_id' => $weak->id]);

        $otherReq = ServiceRequest::factory()->create(['service_id' => $service->id]);
        $offer = $otherReq->dispatchOffers()->create([
            'provider_profile_id' => $weak->id,
            'attempt_number' => 1,
            'rank' => 1,
            'match_score' => 0.5,
            'distance_km' => 2.0,
            'sent_at' => now()->subMinutes(10),
            'expires_at' => now()->subMinutes(8),
        ]);
        $offer->status = DispatchOfferStatus::Declined;
        $offer->save();

        $weights = MatchingWeights::current();

        $bestScore = $weights->score($best->fresh(), $request);
        $weakScore = $weights->score($weak->fresh(), $request);

        $this->assertGreaterThan($weakScore, $bestScore);
        $this->assertLessThanOrEqual(1.0, $bestScore);
        $this->assertGreaterThanOrEqual(0.0, $weakScore);

        $this->assertSame(100.0, $best->fresh()->acceptanceRate());
        $this->assertSame(0.0, $weak->fresh()->acceptanceRate());
        $this->assertSame(0, $best->fresh()->currentWorkload());
        $this->assertSame(3, $weak->fresh()->currentWorkload());

        $breakdownText = $weights->breakdown($best->fresh(), $request);
        $this->assertStringContainsString('Distance:', $breakdownText);
        $this->assertStringContainsString('Rating:', $breakdownText);
        $this->assertStringContainsString('Acceptance rate:', $breakdownText);
        $this->assertStringContainsString('Response time:', $breakdownText);
        $this->assertStringContainsString('Reliability:', $breakdownText);
        $this->assertStringContainsString('Current workload:', $breakdownText);
    }

    public function test_custom_weights_can_prioritize_reliability_over_distance(): void
    {
        $service = Service::factory()->create();
        $request = ServiceRequest::factory()->create([
            'service_id' => $service->id,
            'area_name' => 'Dhanmondi',
        ]);

        // Close but low reliability (cancelled by provider)
        $close = $this->makeProvider('Close Unreliable', 23.7462, 90.3745, 10, [[$service, 700]]);
        Booking::factory()->cancelledBy(UserRole::Provider)->create(['provider_profile_id' => $close->id]);

        // Farther (~5.3 km) with 100% reliability
        $farReliable = $this->makeProvider('Far Reliable', 23.7925, 90.4078, 10, [[$service, 700]]);
        Booking::factory()->completed()->create(['provider_profile_id' => $farReliable->id]);

        $reliabilityFocused = MatchingWeights::create([
            'distance_weight' => 0.10,
            'rating_weight' => 0.0,
            'acceptance_weight' => 0.0,
            'response_weight' => 0.0,
            'reliability_weight' => 0.90,
            'workload_weight' => 0.0,
        ]);

        $this->assertGreaterThan(
            $reliabilityFocused->score($close->fresh(), $request),
            $reliabilityFocused->score($farReliable->fresh(), $request),
        );

        $distanceFocused = MatchingWeights::create([
            'distance_weight' => 0.95,
            'rating_weight' => 0.0,
            'acceptance_weight' => 0.0,
            'response_weight' => 0.0,
            'reliability_weight' => 0.05,
            'workload_weight' => 0.0,
        ]);

        $this->assertGreaterThan(
            $distanceFocused->score($farReliable->fresh(), $request),
            $distanceFocused->score($close->fresh(), $request),
        );
    }
}
