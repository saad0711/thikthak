<?php

namespace Tests\Feature;

use App\Enums\QuotationStatus;
use App\Enums\QuoteItemType;
use App\Enums\ServiceRequestStatus;
use App\Models\Booking;
use App\Models\ProviderProfile;
use App\Models\Quotation;
use App\Models\Service;
use App\Models\ServiceCategory;
use App\Models\ServiceRequest;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class QuotationTest extends TestCase
{
    use RefreshDatabase;

    private Service $acService;
    private Service $plumbingService;
    private User $customer;
    private User $providerUser;
    private ProviderProfile $providerProfile;

    protected function setUp(): void
    {
        parent::setUp();

        $category = ServiceCategory::factory()->create(['is_active' => true]);
        $this->acService = Service::factory()->for($category, 'category')->create([
            'name' => 'AC servicing',
            'is_active' => true,
        ]);
        $this->plumbingService = Service::factory()->for($category, 'category')->create([
            'name' => 'Pipe leak repair',
            'is_active' => true,
        ]);

        $this->customer = User::factory()->customer()->create(['area' => 'Dhanmondi']);

        $this->providerUser = User::factory()->provider()->create(['area' => 'Mirpur']);
        $this->providerProfile = $this->providerUser->providerProfile;
        $this->providerProfile->update([
            'area_name' => 'Mirpur',
            'latitude' => 23.8223,
            'longitude' => 90.3654,
            'radius_km' => 12, // Covers Dhanmondi (~8.5 km away), excludes far areas
            'verified_at' => now(),
        ]);
        $this->providerProfile->services()->attach($this->acService->id, ['price' => 1200]);
    }

    public function test_job_board_shows_matching_open_and_quoted_requests_and_excludes_others(): void
    {
        // Matching service & within radius (Dhanmondi -> Mirpur ~8.5km <= 12km)
        $matchingOpen = ServiceRequest::factory()->for($this->customer, 'customer')->create([
            'service_id' => $this->acService->id,
            'title' => 'Matching AC Job',
            'area_name' => 'Dhanmondi',
            'deadline' => today()->addDays(4),
        ]);

        // Unmatched service (plumbing, provider only offers AC)
        ServiceRequest::factory()->for($this->customer, 'customer')->create([
            'service_id' => $this->plumbingService->id,
            'title' => 'Unmatched Plumbing Job',
            'area_name' => 'Dhanmondi',
            'deadline' => today()->addDays(4),
        ]);

        // Already assigned (should not appear)
        $assigned = ServiceRequest::factory()->for($this->customer, 'customer')->create([
            'service_id' => $this->acService->id,
            'title' => 'Assigned AC Job',
            'area_name' => 'Dhanmondi',
            'deadline' => today()->addDays(4),
        ]);
        $assigned->status = ServiceRequestStatus::Assigned;
        $assigned->save();

        // Overdue deadline (should not appear)
        ServiceRequest::factory()->for($this->customer, 'customer')->create([
            'service_id' => $this->acService->id,
            'title' => 'Overdue AC Job',
            'area_name' => 'Dhanmondi',
            'deadline' => today()->subDay(),
        ]);

        // Outside radius (Jatrabari -> Mirpur is > 14km)
        ServiceRequest::factory()->for($this->customer, 'customer')->create([
            'service_id' => $this->acService->id,
            'title' => 'Far Away AC Job',
            'area_name' => 'Jatrabari',
            'deadline' => today()->addDays(4),
        ]);

        $response = $this->actingAs($this->providerUser)->get(route('provider.jobs.index'));

        $response->assertOk();
        $response->assertSee($matchingOpen->title);
        $response->assertDontSee('Unmatched Plumbing Job');
        $response->assertDontSee('Assigned AC Job');
        $response->assertDontSee('Overdue AC Job');
        $response->assertDontSee('Far Away AC Job');
    }

    public function test_unverified_provider_cannot_submit_quotation(): void
    {
        $this->providerProfile->update(['verified_at' => null]);

        $request = ServiceRequest::factory()->for($this->customer, 'customer')->create([
            'service_id' => $this->acService->id,
            'area_name' => 'Dhanmondi',
            'deadline' => today()->addDays(5),
        ]);

        $this->actingAs($this->providerUser)
            ->get(route('provider.quotations.create', $request))
            ->assertForbidden();

        $this->actingAs($this->providerUser)
            ->post(route('provider.quotations.store', $request), $this->validQuotePayload())
            ->assertForbidden();

        $this->assertDatabaseCount('quotations', 0);
    }

    public function test_customer_cannot_access_provider_job_board(): void
    {
        $this->actingAs($this->customer)
            ->get(route('provider.jobs.index'))
            ->assertForbidden();
    }

    public function test_verified_provider_can_submit_itemized_quotation_and_request_becomes_quoted(): void
    {
        $request = ServiceRequest::factory()->for($this->customer, 'customer')->create([
            'service_id' => $this->acService->id,
            'area_name' => 'Dhanmondi',
            'deadline' => today()->addDays(5),
        ]);

        $response = $this->actingAs($this->providerUser)
            ->post(route('provider.quotations.store', $request), $this->validQuotePayload());

        $response->assertRedirect(route('provider.jobs.show', $request));
        $response->assertSessionHas('status');

        $this->assertSame(ServiceRequestStatus::Quoted, $request->fresh()->status);

        $quotation = Quotation::first();
        $this->assertNotNull($quotation);
        $this->assertCount(3, $quotation->items);
        // 1*800 + 2*200 + 1*100 = 1300
        $this->assertEquals(1300.0, $quotation->total());

        // F11: the customer is told a quotation has arrived.
        $this->assertDatabaseHas('app_notifications', [
            'user_id' => $this->customer->id,
            'event_type' => 'quotation.received',
        ]);
    }

    public function test_quotation_validation_rejects_invalid_inputs(): void
    {
        $request = ServiceRequest::factory()->for($this->customer, 'customer')->create([
            'service_id' => $this->acService->id,
            'area_name' => 'Dhanmondi',
            'deadline' => today()->addDays(5),
        ]);

        // Past valid_until & empty items
        $this->actingAs($this->providerUser)
            ->post(route('provider.quotations.store', $request), [
                'duration_hours' => 0,
                'valid_until' => today()->subDay()->toDateString(),
                'items' => [],
            ])
            ->assertSessionHasErrors(['duration_hours', 'valid_until', 'items']);

        // Zero total
        $this->actingAs($this->providerUser)
            ->post(route('provider.quotations.store', $request), [
                'duration_hours' => 1,
                'valid_until' => today()->addDays(3)->toDateString(),
                'items' => [
                    ['type' => QuoteItemType::Labour->value, 'description' => 'Free visit', 'quantity' => 1, 'unit_price' => 0],
                ],
            ])
            ->assertSessionHasErrors(['items']);
    }

    public function test_provider_cannot_submit_two_active_quotes_for_same_request(): void
    {
        $request = ServiceRequest::factory()->for($this->customer, 'customer')->create([
            'service_id' => $this->acService->id,
            'area_name' => 'Dhanmondi',
            'deadline' => today()->addDays(5),
        ]);

        $this->actingAs($this->providerUser)
            ->post(route('provider.quotations.store', $request), $this->validQuotePayload())
            ->assertRedirect();

        $this->actingAs($this->providerUser)
            ->post(route('provider.quotations.store', $request), $this->validQuotePayload())
            ->assertForbidden();

        $this->assertDatabaseCount('quotations', 1);
    }

    public function test_provider_can_revise_and_withdraw_own_quote_but_not_anothers(): void
    {
        $request = ServiceRequest::factory()->for($this->customer, 'customer')->create([
            'service_id' => $this->acService->id,
            'area_name' => 'Dhanmondi',
            'deadline' => today()->addDays(5),
        ]);

        $quote = Quotation::submit($request, $this->providerProfile, [
            'duration_hours' => 2,
            'valid_until' => today()->addDays(5)->toDateString(),
        ], [
            ['type' => QuoteItemType::Labour->value, 'description' => 'Initial work', 'quantity' => 1, 'unit_price' => 900],
        ]);

        // Another provider cannot edit or withdraw
        $otherProvider = User::factory()->provider()->create();
        $otherProvider->providerProfile->update(['verified_at' => now()]);

        $this->actingAs($otherProvider)->put(route('provider.quotations.update', $quote), $this->validQuotePayload())->assertForbidden();
        $this->actingAs($otherProvider)->patch(route('provider.quotations.withdraw', $quote))->assertForbidden();

        // Owner revises quote
        $this->actingAs($this->providerUser)
            ->put(route('provider.quotations.update', $quote), [
                'duration_hours' => 3.5,
                'valid_until' => today()->addDays(10)->toDateString(),
                'items' => [
                    ['type' => QuoteItemType::Labour->value, 'description' => 'Revised scope', 'quantity' => 1, 'unit_price' => 1100],
                ],
            ])
            ->assertRedirect(route('provider.jobs.show', $request));

        $quote->refresh();
        $this->assertEquals(1100.0, $quote->total());
        $this->assertEquals(3.5, (float) $quote->duration_hours);

        // Owner withdraws quote
        $this->actingAs($this->providerUser)
            ->patch(route('provider.quotations.withdraw', $quote))
            ->assertRedirect(route('provider.quotations.index'));

        $this->assertSame(QuotationStatus::Withdrawn, $quote->fresh()->status);

        // Withdrawn quote cannot be revised anymore
        $this->actingAs($this->providerUser)
            ->put(route('provider.quotations.update', $quote), $this->validQuotePayload())
            ->assertForbidden();
    }

    public function test_customer_accepting_quote_creates_booking_and_auto_rejects_other_quotes(): void
    {
        $request = ServiceRequest::factory()->for($this->customer, 'customer')->create([
            'service_id' => $this->acService->id,
            'area_name' => 'Dhanmondi',
            'deadline' => today()->addDays(5),
        ]);

        $providerBUser = User::factory()->provider()->create();
        $providerB = $providerBUser->providerProfile;
        $providerB->update(['verified_at' => now()]);

        $quote1 = Quotation::submit($request, $this->providerProfile, [
            'duration_hours' => 2,
            'valid_until' => today()->addDays(5)->toDateString(),
        ], [
            ['type' => QuoteItemType::Labour->value, 'description' => 'AC cleaning', 'quantity' => 1, 'unit_price' => 1000],
        ]);

        $quote2 = Quotation::submit($request->fresh(), $providerB, [
            'duration_hours' => 2,
            'valid_until' => today()->addDays(5)->toDateString(),
        ], [
            ['type' => QuoteItemType::Labour->value, 'description' => 'AC cleaning + gas', 'quantity' => 1, 'unit_price' => 1400],
        ]);

        // Customer sees both quotes on request page
        $this->actingAs($this->customer)
            ->get(route('requests.show', $request))
            ->assertOk()
            ->assertSee('Quotations Received (2)')
            ->assertSee('৳1,000')
            ->assertSee('৳1,400');

        // Customer accepts quote1
        $this->actingAs($this->customer)
            ->post(route('requests.quotes.accept', [$request, $quote1]))
            ->assertRedirect(route('requests.show', $request));

        $this->assertSame(QuotationStatus::Accepted, $quote1->fresh()->status);
        $this->assertSame(QuotationStatus::Rejected, $quote2->fresh()->status);
        $this->assertSame(ServiceRequestStatus::Assigned, $request->fresh()->status);

        $booking = Booking::where('service_request_id', $request->id)->first();
        $this->assertNotNull($booking);
        $this->assertSame($quote1->id, $booking->quotation_id);
        $this->assertEquals(1000.0, $booking->payable());
    }

    public function test_customer_cannot_accept_expired_quote_or_another_customers_quote(): void
    {
        $request = ServiceRequest::factory()->for($this->customer, 'customer')->create([
            'service_id' => $this->acService->id,
            'area_name' => 'Dhanmondi',
            'deadline' => today()->addDays(5),
        ]);

        $quote = Quotation::submit($request, $this->providerProfile, [
            'duration_hours' => 2,
            'valid_until' => today()->addDays(2)->toDateString(),
        ], [
            ['type' => QuoteItemType::Labour->value, 'description' => 'AC service', 'quantity' => 1, 'unit_price' => 950],
        ]);

        // Other customer gets 403
        $otherCustomer = User::factory()->customer()->create();
        $this->actingAs($otherCustomer)
            ->post(route('requests.quotes.accept', [$request, $quote]))
            ->assertForbidden();

        // Expire the quote
        $quote->update(['valid_until' => today()->subDay()]);

        $this->actingAs($this->customer)
            ->post(route('requests.quotes.accept', [$request, $quote]))
            ->assertForbidden();

        $this->assertDatabaseCount('bookings', 0);
    }

    public function test_customer_can_reject_a_quote(): void
    {
        $request = ServiceRequest::factory()->for($this->customer, 'customer')->create([
            'service_id' => $this->acService->id,
            'area_name' => 'Dhanmondi',
            'deadline' => today()->addDays(5),
        ]);

        $quote = Quotation::submit($request, $this->providerProfile, [
            'duration_hours' => 2,
            'valid_until' => today()->addDays(3)->toDateString(),
        ], [
            ['type' => QuoteItemType::Labour->value, 'description' => 'Work', 'quantity' => 1, 'unit_price' => 950],
        ]);

        $this->actingAs($this->customer)
            ->post(route('requests.quotes.reject', [$request, $quote]))
            ->assertRedirect(route('requests.show', $request));

        $this->assertSame(QuotationStatus::Rejected, $quote->fresh()->status);
        $this->assertSame(ServiceRequestStatus::Quoted, $request->fresh()->status);
    }

    private function validQuotePayload(): array
    {
        return [
            'duration_hours' => 2.5,
            'valid_until' => today()->addDays(5)->toDateString(),
            'notes' => 'Guaranteed service',
            'items' => [
                ['type' => QuoteItemType::Labour->value, 'description' => 'Technician fee', 'quantity' => 1, 'unit_price' => 800],
                ['type' => QuoteItemType::Materials->value, 'description' => 'Capacitor', 'quantity' => 2, 'unit_price' => 200],
                ['type' => QuoteItemType::Other->value, 'description' => 'Conveyance', 'quantity' => 1, 'unit_price' => 100],
            ],
        ];
    }
}
