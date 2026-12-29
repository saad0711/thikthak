<?php

namespace Tests\Feature;

use App\Enums\ServiceRequestMode;
use App\Enums\UserRole;
use App\Models\Booking;
use App\Models\DispatchOffer;
use App\Models\MatchingWeights;
use App\Models\Quotation;
use App\Models\Service;
use App\Models\ServiceRequest;
use App\Models\User;
use App\Services\InstantDispatcher;
use App\Services\SmartMatcher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\MakesProviders;
use Tests\TestCase;

class SmartMatchingTest extends TestCase
{
    use MakesProviders, RefreshDatabase;

    private Service $service;
    private User $customer;
    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->service = Service::factory()->create(['name' => 'AC servicing']);
        $this->customer = User::factory()->customer()->create(['area' => 'Dhanmondi']);
        $this->admin = User::factory()->admin()->create();
    }

    public function test_smart_matcher_filters_only_verified_online_in_radius_matching_providers(): void
    {
        $eligible = $this->makeProvider('Eligible Online', 23.7470, 90.3750, 8, [[$this->service, 1000]]);
        $eligible->update(['is_online' => true]);

        // Ineligible 1: offline
        $offline = $this->makeProvider('Offline Pro', 23.7465, 90.3745, 8, [[$this->service, 1000]]);
        $offline->update(['is_online' => false]);

        // Ineligible 2: unverified
        $unverified = $this->makeProvider('Unverified Pro', 23.7465, 90.3745, 8, [[$this->service, 1000]], verified: false);
        $unverified->update(['is_online' => true]);

        // Ineligible 3: wrong service
        $otherService = Service::factory()->create(['name' => 'Plumbing']);
        $wrongService = $this->makeProvider('Plumber Pro', 23.7465, 90.3745, 8, [[$otherService, 800]]);
        $wrongService->update(['is_online' => true]);

        // Ineligible 4: outside radius (~5.3 km from Dhanmondi with 2 km radius)
        $outOfRadius = $this->makeProvider('Too Far', 23.7925, 90.4078, 2, [[$this->service, 900]]);
        $outOfRadius->update(['is_online' => true]);

        $request = ServiceRequest::factory()->for($this->customer, 'customer')->create([
            'service_id' => $this->service->id,
            'area_name' => 'Dhanmondi',
        ]);

        $ranked = app(SmartMatcher::class)->rankForRequest($request);

        $this->assertCount(1, $ranked);
        $this->assertTrue($ranked->first()['profile']->is($eligible));
    }

    public function test_admin_can_view_and_update_matching_weights_and_inspect_breakdown(): void
    {
        $pro = $this->makeProvider('Verified Tech', 23.7465, 90.3755, 8, [[$this->service, 1100]]);
        $pro->update(['is_online' => true]);

        $request = ServiceRequest::factory()->for($this->customer, 'customer')->create([
            'service_id' => $this->service->id,
            'title' => 'Fix bedroom AC unit',
            'area_name' => 'Dhanmondi',
        ]);

        $this->actingAs($this->admin)
            ->get(route('admin.matching.edit', ['request' => $request->id]))
            ->assertOk()
            ->assertSee('Smart Matching & Dispatch Engine')
            ->assertSee('Verified Tech')
            ->assertSee('Distance proximity')
            ->assertSee('Score Breakdown Inspector');

        $this->actingAs($this->admin)
            ->put(route('admin.matching.update'), [
                'distance_weight' => 0.45,
                'rating_weight' => 0.25,
                'acceptance_weight' => 0.10,
                'response_weight' => 0.10,
                'reliability_weight' => 0.05,
                'workload_weight' => 0.05,
            ])
            ->assertRedirect(route('admin.matching.edit'))
            ->assertSessionHas('status');

        $current = MatchingWeights::current();
        $this->assertEqualsWithDelta(0.45, $current->distance_weight, 0.0001);
        $this->assertSame($this->admin->id, $current->updated_by);

        $this->actingAs($this->admin)
            ->post(route('admin.matching.reset'))
            ->assertRedirect(route('admin.matching.edit'));

        $this->assertEqualsWithDelta(0.30, MatchingWeights::current()->distance_weight, 0.0001);
    }

    public function test_matching_weights_validation_and_role_protection(): void
    {
        // Customer and provider receive 403 Forbidden
        $this->actingAs($this->customer)->get(route('admin.matching.edit'))->assertForbidden();

        $providerUser = $this->makeProvider('Some Pro', 23.7465, 90.3755, 8, [[$this->service, 1000]])->user;
        $this->actingAs($providerUser)->put(route('admin.matching.update'), MatchingWeights::defaults())->assertForbidden();

        // All zeros rejected
        $this->actingAs($this->admin)
            ->put(route('admin.matching.update'), [
                'distance_weight' => 0,
                'rating_weight' => 0,
                'acceptance_weight' => 0,
                'response_weight' => 0,
                'reliability_weight' => 0,
                'workload_weight' => 0,
            ])
            ->assertSessionHasErrors('distance_weight');
    }

    public function test_instant_dispatch_uses_current_matching_weights_and_records_weights_id(): void
    {
        $weights = MatchingWeights::create([
            'distance_weight' => 0.05,
            'rating_weight' => 0.0,
            'acceptance_weight' => 0.0,
            'response_weight' => 0.0,
            'reliability_weight' => 0.95,
            'workload_weight' => 0.0,
        ]);

        // Closer provider who cancelled a prior booking (0% reliability)
        $closeUnreliable = $this->makeProvider('Close Unreliable', 23.7462, 90.3744, 6, [[$this->service, 700]]);
        $closeUnreliable->update(['is_online' => true]);
        Booking::factory()->cancelledBy(UserRole::Provider)->create(['provider_profile_id' => $closeUnreliable->id]);

        // Slightly farther provider (~1.5 km, still inside 3 km ring) with 100% reliability
        $farReliable = $this->makeProvider('Reliable Pro', 23.7570, 90.3820, 6, [[$this->service, 800]]);
        $farReliable->update(['is_online' => true]);
        Booking::factory()->completed()->create(['provider_profile_id' => $farReliable->id]);

        $request = app(InstantDispatcher::class)->start($this->customer, $this->service, [
            'description' => 'AC stopped cooling suddenly',
            'area_name' => 'Dhanmondi',
        ]);

        $topOffer = DispatchOffer::query()
            ->where('service_request_id', $request->id)
            ->orderBy('rank')
            ->firstOrFail();

        $this->assertTrue($topOffer->providerProfile->is($farReliable));
        $this->assertSame($weights->id, $topOffer->matching_weights_id);
        $this->assertEquals(1, $topOffer->rank);
    }

    public function test_quote_request_page_suggests_ranked_providers_with_score_breakdown(): void
    {
        $suggested = $this->makeProvider('Suggested Pro', 23.7470, 90.3755, 8, [[$this->service, 1000]]);
        $suggested->update(['is_online' => true]);

        $quotedAlready = $this->makeProvider('Already Quoted Pro', 23.7465, 90.3748, 8, [[$this->service, 950]]);
        $quotedAlready->update(['is_online' => true]);

        $request = ServiceRequest::factory()->for($this->customer, 'customer')->create([
            'service_id' => $this->service->id,
            'area_name' => 'Dhanmondi',
            'request_mode' => ServiceRequestMode::Quote,
            'deadline' => today()->addDays(5),
        ]);

        Quotation::submit($request, $quotedAlready, [
            'duration_hours' => 2,
            'valid_until' => today()->addDays(4)->toDateString(),
        ], [
            ['type' => 'labour', 'description' => 'Inspection', 'quantity' => 1, 'unit_price' => 950],
        ]);

        $this->actingAs($this->customer)
            ->get(route('requests.show', $request->fresh()))
            ->assertOk()
            ->assertSee('Suggested Providers (Smart Match)')
            ->assertSee('Suggested Pro')
            ->assertSee('Inspect score breakdown');
    }
}
