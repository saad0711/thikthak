<?php

namespace Tests\Feature\Bookings;

use App\Enums\BookingStatus;
use App\Enums\UserRole;
use App\Models\Booking;
use App\Models\ProviderProfile;
use App\Models\Service;
use App\Models\User;
use App\Services\BookingScheduler;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\MakesProviders;
use Tests\TestCase;

/**
 * F7, provider side: the bookings list, provider cancellations and the reliability score,
 * plus the booked slots in F14's week calendar.
 */
class ProviderBookingTest extends TestCase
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
        $this->provider = $this->makeProvider('Mirpur Plumber', 23.8069, 90.3687, 10, [[$this->service, 900]]);
        $this->customer = User::factory()->customer()->create(['name' => 'Nusrat Jahan', 'area' => 'Mirpur']);
    }

    private function book(string $start): Booking
    {
        return app(BookingScheduler::class)->book($this->customer, $this->provider, $this->service,
            CarbonImmutable::parse($start), ['description' => 'Leaking pipe in the bathroom.', 'area_name' => 'Mirpur']);
    }

    public function test_the_provider_sees_bookings_made_in_their_slots(): void
    {
        $this->book('2026-12-07 10:00');

        $this->actingAs($this->provider->user)->get(route('provider.bookings.index'))
            ->assertOk()
            ->assertSee('Pipe leak repair for Nusrat Jahan')
            ->assertSee('Leaking pipe in the bathroom.')
            ->assertSee('100%');
    }

    public function test_a_provider_cancellation_needs_a_reason_and_lowers_reliability(): void
    {
        $kept = $this->book('2026-12-07 10:00');
        $dropped = $this->book('2026-12-08 10:00');

        $this->actingAs($this->provider->user)
            ->post(route('provider.bookings.cancel', $dropped), ['cancel_reason' => ''])
            ->assertSessionHasErrors('cancel_reason');

        $this->actingAs($this->provider->user)
            ->post(route('provider.bookings.cancel', $dropped), ['cancel_reason' => 'My van broke down.'])
            ->assertRedirect(route('provider.bookings.index'));

        $dropped->refresh();
        $this->assertSame(BookingStatus::Cancelled, $dropped->status);
        $this->assertSame(UserRole::Provider, $dropped->cancelled_by);
        $this->assertSame(BookingStatus::Confirmed, $kept->fresh()->status);

        // 1 of 2 bookings cancelled by the provider.
        $this->assertSame(50.0, $this->provider->reliabilityScore());
    }

    public function test_customer_cancellations_do_not_lower_the_providers_reliability(): void
    {
        $this->assertSame(100.0, $this->provider->reliabilityScore());

        $this->book('2026-12-07 10:00')->cancel(UserRole::Customer);

        $this->assertSame(100.0, $this->provider->reliabilityScore());
    }

    public function test_a_provider_cannot_cancel_another_providers_booking(): void
    {
        $booking = $this->book('2026-12-07 10:00');
        $otherProvider = User::factory()->provider()->create();

        $this->actingAs($otherProvider)
            ->post(route('provider.bookings.cancel', $booking), ['cancel_reason' => 'Not my job.'])
            ->assertForbidden();

        $this->assertSame(BookingStatus::Confirmed, $booking->fresh()->status);
    }

    public function test_the_week_calendar_shows_bookings_and_removes_their_slots(): void
    {
        $this->book('2026-12-07 10:00');

        $response = $this->actingAs($this->provider->user)
            ->get(route('provider.schedule.week', ['date' => '2026-12-07']))
            ->assertOk()
            ->assertSee('Booked 10:00 AM')
            ->assertSee('Nusrat Jahan');

        $monday = collect($response->viewData('weekDays'))->first(fn ($day) => $day['date']->toDateString() === '2026-12-07');
        $this->assertNotContains('10:00', $monday['slots']);
        $this->assertContains('11:00', $monday['slots']);
    }

    public function test_the_dashboard_summarises_upcoming_bookings(): void
    {
        $this->book('2026-12-07 10:00');

        $this->actingAs($this->provider->user)->get(route('provider.dashboard'))
            ->assertSee('1 upcoming booking')
            ->assertSee('Mon, 7 Dec at 10:00 am');
    }
}
