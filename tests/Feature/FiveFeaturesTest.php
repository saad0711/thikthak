<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\Payment;
use App\Models\PromoCode;
use App\Models\ProviderProfile;
use App\Models\Review;
use App\Models\Service;
use App\Models\ServiceRequest;
use App\Models\ServiceRequestProviderResponse;
use App\Models\ServiceCategory;
use App\Models\User;
use App\Models\VerificationRequest;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;
use Carbon\Carbon;

class FiveFeaturesTest extends TestCase
{
    use RefreshDatabase;

    public function test_provider_can_submit_and_admin_can_approve_a_verification(): void
    {
        Storage::fake('local');
        $provider = User::factory()->provider()->create();
        $admin = User::factory()->admin()->create();

        $this->actingAs($provider)->post(route('provider.verification.store'), [
            'nid_number' => '1234567890',
            'nid_front' => UploadedFile::fake()->image('front.jpg'),
            'nid_back' => UploadedFile::fake()->image('back.png'),
        ])->assertRedirect(route('provider.verification.show'));

        $request = VerificationRequest::firstOrFail();
        $this->assertSame('pending', $request->status);
        Storage::disk('local')->assertExists($request->nid_front_path);

        $this->actingAs($admin)->post(route('admin.verifications.approve', $request))->assertRedirect();
        $this->assertSame('approved', $request->fresh()->status);
        $this->assertNotNull($provider->providerProfile->fresh()->verified_at);
    }

    public function test_verification_documents_are_not_available_to_another_provider(): void
    {
        Storage::fake('local');
        $provider = User::factory()->provider()->create();
        $other = User::factory()->provider()->create();
        $record = VerificationRequest::create([
            'provider_profile_id' => $provider->providerProfile->id, 'nid_number' => '1234567890',
            'nid_front_path' => 'verifications/front.jpg', 'nid_back_path' => 'verifications/back.jpg',
        ]);
        Storage::disk('local')->put($record->nid_front_path, 'fake');

        $this->actingAs($other)->get(route('verification-documents.show', [$record, 'nid_front']))->assertForbidden();
    }

    public function test_booking_tracking_requires_correct_sequence_and_start_code(): void
    {
        [$booking] = array_values(Booking::createFor($this->bookingAttributes()));
        $provider = $booking->providerProfile->user;

        $this->actingAs($provider)->patch(route('bookings.status.update', $booking), ['status' => 'arrived'])->assertStatus(422);
        $this->actingAs($provider)->patch(route('bookings.status.update', $booking), ['status' => 'on_the_way'])->assertRedirect();
        $this->actingAs($provider)->patch(route('bookings.status.update', $booking), ['status' => 'arrived'])->assertRedirect();
        $this->actingAs($provider)->patch(route('bookings.status.update', $booking), ['status' => 'in_progress', 'start_code' => '0000'])->assertStatus(422);
    }

    public function test_promo_discount_is_capped_and_cannot_exceed_booking_value(): void
    {
        $booking = Booking::create($this->bookingAttributes());
        $promo = PromoCode::create(['code' => 'SAVE50', 'discount_type' => 'percentage', 'discount_value' => 50, 'min_order_amount' => 0, 'max_discount' => 100, 'starts_at' => now()->subDay(), 'expires_at' => now()->addDay(), 'is_active' => true]);
        $this->assertSame(100.0, $promo->discountFor($booking));
    }

    public function test_customer_can_compare_two_real_provider_profiles(): void
    {
        $first = User::factory()->provider()->create()->providerProfile;
        $second = User::factory()->provider()->create()->providerProfile;

        $this->get(route('providers.compare', ['providers' => $first->id.','.$second->id]))
            ->assertOk()->assertSee($first->user->name)->assertSee($second->user->name);
    }

    public function test_provider_first_response_is_recorded_once_from_server_timestamps(): void
    {
        $customer = User::factory()->customer()->create();
        $provider = User::factory()->provider()->create();
        $service = Service::factory()->create();
        $provider->providerProfile->services()->attach($service, ['price' => 500]);
        Carbon::setTestNow('2026-11-29 10:00:00');
        $request = ServiceRequest::factory()->create(['customer_id' => $customer->id, 'service_id' => $service->id]);
        $response = ServiceRequestProviderResponse::firstOrFail();
        Carbon::setTestNow('2026-11-29 10:30:00');

        $this->actingAs($provider)->post(route('provider.requests.respond', $request))->assertRedirect();
        $this->assertSame(1800, $response->fresh()->responseSeconds());
        $this->actingAs($provider)->post(route('provider.requests.respond', $request))->assertRedirect();
        $this->assertDatabaseCount('service_request_provider_responses', 1);
        $this->assertSame(1800, $response->fresh()->responseSeconds());
        Carbon::setTestNow();
    }

    public function test_customer_cannot_record_a_provider_response_or_supply_timestamps(): void
    {
        $customer = User::factory()->customer()->create();
        $provider = User::factory()->provider()->create();
        $service = Service::factory()->create();
        $provider->providerProfile->services()->attach($service, ['price' => 500]);
        $request = ServiceRequest::factory()->create(['customer_id' => $customer->id, 'service_id' => $service->id]);

        $this->actingAs($customer)->post(route('provider.requests.respond', $request), ['first_responded_at' => now()->subDay()])->assertForbidden();
        $this->assertNull(ServiceRequestProviderResponse::firstOrFail()->first_responded_at);
    }

    public function test_comparison_uses_actual_average_response_time_and_handles_no_data(): void
    {
        $customer = User::factory()->customer()->create();
        $first = User::factory()->provider()->create()->providerProfile;
        $second = User::factory()->provider()->create()->providerProfile;
        $service = Service::factory()->create();
        $first->services()->attach($service, ['price' => 500]);
        $request = ServiceRequest::factory()->create(['customer_id' => $customer->id, 'service_id' => $service->id]);
        $record = ServiceRequestProviderResponse::where('provider_profile_id', $first->id)->firstOrFail();
        $record->update(['made_available_at' => now()->subMinutes(30), 'first_responded_at' => now()]);

        $this->get(route('providers.compare', ['providers' => $first->id.','.$second->id]))
            ->assertOk()->assertSee('30 min')->assertSee('Not enough response data yet.');
    }

    public function test_completed_booking_is_auto_confirmed_after_24_hours_only_once(): void
    {
        $booking = Booking::create(array_merge($this->bookingAttributes(), ['status' => 'completed', 'completed_at' => now()->subDay()]));

        $this->artisan('bookings:auto-confirm')->assertSuccessful();
        $confirmedAt = $booking->fresh()->customer_confirmed_at;
        $this->assertNotNull($confirmedAt);
        $this->artisan('bookings:auto-confirm')->assertSuccessful();
        $this->assertTrue($confirmedAt->equalTo($booking->fresh()->customer_confirmed_at));
    }

    public function test_only_customer_with_completed_paid_confirmed_booking_can_review_once(): void
    {
        $booking = Booking::create(array_merge($this->bookingAttributes(), ['status' => 'completed', 'completed_at' => now(), 'customer_confirmed_at' => now()]));
        Payment::create(['booking_id' => $booking->id, 'method' => 'cash', 'status' => 'paid', 'amount' => $booking->agreed_price, 'paid_at' => now()]);
        $this->assertTrue($booking->fresh()->eligibleForReview());

        $this->actingAs($booking->customer)->post(route('bookings.reviews.store', $booking), ['quality_score' => 5, 'punctuality_score' => 4, 'value_score' => 5, 'comment' => 'Excellent service.'])->assertRedirect();
        $this->assertDatabaseCount('reviews', 1);
        $this->actingAs($booking->customer)->post(route('bookings.reviews.store', $booking), ['quality_score' => 5, 'punctuality_score' => 4, 'value_score' => 5])->assertStatus(422);
    }

    /** @return array<string, mixed> */
    private function bookingAttributes(): array
    {
        $customer = User::factory()->customer()->create();
        $provider = User::factory()->provider()->create();
        $service = Service::factory()->create();
        return ['customer_id' => $customer->id, 'provider_profile_id' => $provider->providerProfile->id, 'service_id' => $service->id, 'agreed_price' => 250];
    }
}
