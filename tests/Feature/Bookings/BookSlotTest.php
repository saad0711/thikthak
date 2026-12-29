<?php

namespace Tests\Feature\Bookings;

use App\Enums\BookingStatus;
use App\Enums\ServiceRequestMode;
use App\Enums\ServiceRequestStatus;
use App\Models\Booking;
use App\Models\ProviderProfile;
use App\Models\Service;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\MakesProviders;
use Tests\TestCase;

/**
 * F7: a customer books one of a provider's free slots.
 * The clock is fixed at Saturday 5 December 2026, 08:00 (Asia/Dhaka).
 */
class BookSlotTest extends TestCase
{
    use MakesProviders, RefreshDatabase;

    private ProviderProfile $provider;

    private Service $service;

    private User $customer;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(CarbonImmutable::parse('2026-12-05 08:00'));

        $this->service = Service::factory()->create(['name' => 'Pipe leak repair']);
        // Mirpur pin, travels 10 km, 60-minute slots, 09:00–17:00 every day.
        $this->provider = $this->makeProvider('Mirpur Plumber', 23.8069, 90.3687, 10, [[$this->service, 900]]);
        $this->customer = User::factory()->customer()->create(['area' => 'Mirpur']);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function bookingData(array $overrides = []): array
    {
        return [
            'service_id' => $this->service->id,
            'date' => '2026-12-07',
            'slot' => '10:00',
            'description' => 'The pipe under the kitchen sink is leaking.',
            'area_name' => 'Mirpur',
            ...$overrides,
        ];
    }

    public function test_the_booking_page_shows_the_day_strip_and_that_days_free_times(): void
    {
        $this->actingAs($this->customer)
            ->get(route('bookings.create', ['providerProfile' => $this->provider, 'date' => '2026-12-07']))
            ->assertOk()
            ->assertSee('Book Mirpur Plumber')
            ->assertSee('8 free')
            ->assertSee('9:00 am')
            ->assertSee('4:00 pm')
            ->assertSee('Confirm booking');
    }

    public function test_a_customer_books_a_free_slot(): void
    {
        $response = $this->actingAs($this->customer)->post(route('bookings.store', $this->provider), $this->bookingData());

        $booking = Booking::sole();
        $response->assertRedirect(route('bookings.show', $booking));

        $this->assertSame('2026-12-07 10:00', $booking->scheduled_start->format('Y-m-d H:i'));
        $this->assertSame('2026-12-07 11:00', $booking->scheduled_end->format('Y-m-d H:i'));
        $this->assertSame('900.00', $booking->agreed_price);
        $this->assertSame(BookingStatus::Confirmed, $booking->status);
        $this->assertTrue($booking->providerProfile->is($this->provider));

        // The customer's job is a "direct" request, already assigned to this provider.
        $serviceRequest = $booking->serviceRequest;
        $this->assertSame($this->customer->id, $serviceRequest->customer_id);
        $this->assertSame(ServiceRequestMode::Direct, $serviceRequest->request_mode);
        $this->assertSame(ServiceRequestStatus::Assigned, $serviceRequest->status);
        $this->assertSame('2026-12-07', $serviceRequest->deadline->toDateString());
    }

    public function test_a_booked_slot_is_no_longer_offered(): void
    {
        $this->actingAs($this->customer)->post(route('bookings.store', $this->provider), $this->bookingData());

        $slots = $this->provider->availableSlots('2026-12-07');

        $this->assertNotContains('10:00', $slots);
        $this->assertContains('09:00', $slots);
        $this->assertContains('11:00', $slots);
    }

    public function test_the_same_slot_cannot_be_booked_twice(): void
    {
        $this->actingAs($this->customer)->post(route('bookings.store', $this->provider), $this->bookingData());

        $someoneElse = User::factory()->customer()->create();
        $this->actingAs($someoneElse)
            ->from(route('bookings.create', ['providerProfile' => $this->provider, 'date' => '2026-12-07']))
            ->post(route('bookings.store', $this->provider), $this->bookingData())
            ->assertSessionHasErrors('slot');

        $this->assertSame(1, Booking::count());
    }

    public function test_times_outside_working_hours_on_a_day_off_or_in_the_past_are_refused(): void
    {
        $this->provider->daysOff()->create(['date' => '2026-12-08', 'reason' => 'Family event']);
        $this->actingAs($this->customer);

        $this->post(route('bookings.store', $this->provider), $this->bookingData(['slot' => '20:00']))->assertSessionHasErrors('slot');
        $this->post(route('bookings.store', $this->provider), $this->bookingData(['slot' => '10:30']))->assertSessionHasErrors('slot');
        $this->post(route('bookings.store', $this->provider), $this->bookingData(['date' => '2026-12-08']))->assertSessionHasErrors('slot');
        $this->post(route('bookings.store', $this->provider), $this->bookingData(['date' => '2026-12-04']))->assertSessionHasErrors('date');
        $this->post(route('bookings.store', $this->provider), $this->bookingData(['date' => '2027-02-01']))->assertSessionHasErrors('date');

        $this->assertSame(0, Booking::count());
    }

    public function test_a_service_the_provider_does_not_offer_cannot_be_booked(): void
    {
        $other = Service::factory()->create();

        $this->actingAs($this->customer)
            ->post(route('bookings.store', $this->provider), $this->bookingData(['service_id' => $other->id]))
            ->assertSessionHasErrors('service_id');
    }

    public function test_the_job_must_be_inside_the_providers_service_area(): void
    {
        // Jatrabari is about 12.7 km from the Mirpur pin; this provider travels 10 km.
        $this->actingAs($this->customer)
            ->post(route('bookings.store', $this->provider), $this->bookingData(['area_name' => 'Jatrabari']))
            ->assertSessionHasErrors(['area_name' => 'Jatrabari is 12.7 km from this provider, outside the 10 km they travel.']);
    }

    public function test_the_description_and_area_are_required(): void
    {
        $this->actingAs($this->customer)
            ->post(route('bookings.store', $this->provider), $this->bookingData(['description' => '', 'area_name' => '']))
            ->assertSessionHasErrors(['description', 'area_name']);
    }

    public function test_only_customers_can_book(): void
    {
        $this->post(route('bookings.store', $this->provider), $this->bookingData())->assertRedirect(route('login'));

        $provider = User::factory()->provider()->create();
        $this->actingAs($provider)->get(route('bookings.create', $this->provider))->assertForbidden();
        $this->actingAs($provider)->post(route('bookings.store', $this->provider), $this->bookingData())->assertForbidden();

        $this->assertSame(0, Booking::count());
    }

    public function test_a_provider_without_working_hours_is_not_taking_bookings(): void
    {
        $noHours = $this->makeProvider('No Hours Yet', 23.8069, 90.3687, 10, [[$this->service, 500]], withHours: false);

        $this->actingAs($this->customer)->get(route('bookings.create', $noHours))->assertForbidden();
        $this->actingAs($this->customer)->get(route('providers.show', $noHours))->assertSee('Not taking bookings right now.');
    }
}
