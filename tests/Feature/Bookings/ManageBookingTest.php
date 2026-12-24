<?php

namespace Tests\Feature\Bookings;

use App\Enums\BookingStatus;
use App\Enums\ServiceRequestStatus;
use App\Enums\UserRole;
use App\Models\Booking;
use App\Models\Conversation;
use App\Models\ProviderProfile;
use App\Models\Service;
use App\Models\ServiceRequest;
use App\Models\User;
use App\Services\BookingScheduler;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\MakesProviders;
use Tests\TestCase;

/**
 * F7: customers see, reschedule, cancel and re-book their bookings.
 * The clock starts at Saturday 5 December 2026, 08:00; the booking is Monday 7 December, 10:00.
 */
class ManageBookingTest extends TestCase
{
    use MakesProviders, RefreshDatabase;

    private ProviderProfile $provider;

    private Service $service;

    private User $customer;

    private Booking $booking;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(CarbonImmutable::parse('2026-12-05 08:00'));

        $this->service = Service::factory()->create(['name' => 'Pipe leak repair']);
        $this->provider = $this->makeProvider('Mirpur Plumber', 23.8069, 90.3687, 10, [[$this->service, 900]]);
        $this->customer = User::factory()->customer()->create(['area' => 'Mirpur']);

        $this->booking = app(BookingScheduler::class)->book(
            $this->customer,
            $this->provider,
            $this->service,
            CarbonImmutable::parse('2026-12-07 10:00'),
            ['description' => 'The kitchen sink pipe leaks at night.', 'area_name' => 'Mirpur'],
        );
    }

    public function test_upcoming_and_past_bookings_are_listed_separately(): void
    {
        $this->actingAs($this->customer)->get(route('bookings.index'))
            ->assertOk()
            ->assertSee('Pipe leak repair with Mirpur Plumber')
            ->assertSee('Upcoming (1)')
            ->assertSee('Past (0)');

        $this->travelTo(CarbonImmutable::parse('2026-12-08 09:00'));

        $this->actingAs($this->customer)->get(route('bookings.index'))->assertSee('No upcoming bookings');
        $this->actingAs($this->customer)->get(route('bookings.index', ['tab' => 'past']))
            ->assertSee('Pipe leak repair with Mirpur Plumber')
            ->assertSee('Book again');
    }

    public function test_a_booking_can_be_moved_to_another_free_slot(): void
    {
        $this->actingAs($this->customer)
            ->patch(route('bookings.update', $this->booking), ['date' => '2026-12-09', 'slot' => '14:00'])
            ->assertRedirect(route('bookings.show', $this->booking));

        $booking = $this->booking->fresh();
        $this->assertSame('2026-12-09 14:00', $booking->scheduled_start->format('Y-m-d H:i'));
        $this->assertSame('2026-12-09 15:00', $booking->scheduled_end->format('Y-m-d H:i'));
        $this->assertSame(BookingStatus::Rescheduled, $booking->status);
        $this->assertSame('2026-12-09', $booking->serviceRequest->deadline->toDateString());

        // The old slot is free again; the new one is taken.
        $this->assertContains('10:00', $this->provider->availableSlots('2026-12-07'));
        $this->assertNotContains('14:00', $this->provider->availableSlots('2026-12-09'));
    }

    public function test_a_booking_cannot_be_moved_into_someone_elses_slot(): void
    {
        $other = User::factory()->customer()->create(['area' => 'Mirpur']);
        app(BookingScheduler::class)->book($other, $this->provider, $this->service, CarbonImmutable::parse('2026-12-09 14:00'),
            ['description' => 'Another job in Mirpur.', 'area_name' => 'Mirpur']);

        $this->actingAs($this->customer)
            ->patch(route('bookings.update', $this->booking), ['date' => '2026-12-09', 'slot' => '14:00'])
            ->assertSessionHasErrors('slot');

        $this->assertSame('2026-12-07 10:00', $this->booking->fresh()->scheduled_start->format('Y-m-d H:i'));
    }

    public function test_rescheduling_closes_24_hours_before_the_start(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-06 11:00')); // 23 hours before

        $this->actingAs($this->customer)
            ->patch(route('bookings.update', $this->booking), ['date' => '2026-12-09', 'slot' => '14:00'])
            ->assertForbidden();

        $this->actingAs($this->customer)->get(route('bookings.edit', $this->booking))
            ->assertRedirect(route('bookings.show', $this->booking))
            ->assertSessionHas('error');
    }

    public function test_cancelling_more_than_24_hours_ahead_is_free_and_releases_the_slot(): void
    {
        $this->actingAs($this->customer)
            ->post(route('bookings.cancel', $this->booking), ['cancel_reason' => 'Fixed it myself.'])
            ->assertRedirect(route('bookings.show', $this->booking))
            ->assertSessionHas('status', 'Your booking is cancelled, free of charge.');

        $booking = $this->booking->fresh();
        $this->assertSame(BookingStatus::Cancelled, $booking->status);
        $this->assertSame(UserRole::Customer, $booking->cancelled_by);
        $this->assertFalse($booking->is_late_cancellation);
        $this->assertSame('Fixed it myself.', $booking->cancel_reason);
        $this->assertSame(ServiceRequestStatus::Cancelled, $booking->serviceRequest->status);
        $this->assertContains('10:00', $this->provider->availableSlots('2026-12-07'));
    }

    public function test_cancelling_within_24_hours_is_flagged_as_late(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-07 08:00')); // 2 hours before

        $this->actingAs($this->customer)->post(route('bookings.cancel', $this->booking));

        $this->assertTrue($this->booking->fresh()->is_late_cancellation);
        $this->actingAs($this->customer)->get(route('bookings.show', $this->booking))->assertSee('Late cancellation');
    }

    public function test_past_or_cancelled_bookings_cannot_be_cancelled_again(): void
    {
        // The booked time has come, but it's not a no-show yet (30 minutes).
        $this->travelTo(CarbonImmutable::parse('2026-12-07 10:29'));
        $this->actingAs($this->customer)->post(route('bookings.cancel', $this->booking))->assertForbidden();
        $this->assertSame(BookingStatus::Confirmed, $this->booking->fresh()->status);

        $this->travelTo(CarbonImmutable::parse('2026-12-07 10:30'));
        $this->post(route('bookings.cancel', $this->booking))->assertRedirect();
        $this->post(route('bookings.cancel', $this->booking))->assertForbidden();
    }

    public function test_the_customer_can_cancel_for_free_when_the_provider_does_not_show_up(): void
    {
        // Saying "On the way" doesn't start the job; only the customer's start code does.
        $this->booking->forceFill(['status' => BookingStatus::OnTheWay])->save();
        $this->travelTo(CarbonImmutable::parse('2026-12-07 10:30'));

        $this->actingAs($this->customer)->get(route('bookings.show', $this->booking))->assertSee('booked time has passed');
        $this->post(route('bookings.cancel', $this->booking))
            ->assertSessionHas('status', 'Your booking is cancelled, free of charge.');

        $booking = $this->booking->fresh();
        $this->assertSame(BookingStatus::Cancelled, $booking->status);
        $this->assertSame(UserRole::Customer, $booking->cancelled_by);
        $this->assertFalse($booking->is_late_cancellation);
        $this->assertSame(ServiceRequestStatus::Cancelled, $booking->serviceRequest->status);
    }

    public function test_a_job_that_started_cannot_be_cancelled_as_a_no_show(): void
    {
        $this->booking->forceFill(['status' => BookingStatus::InProgress])->save();
        $this->travelTo(CarbonImmutable::parse('2026-12-07 12:00'));

        $this->actingAs($this->customer)->post(route('bookings.cancel', $this->booking))->assertForbidden();
    }

    public function test_the_provider_cannot_cancel_after_the_booked_time(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-07 12:00'));

        $this->actingAs($this->provider->user)
            ->post(route('provider.bookings.cancel', $this->booking), ['cancel_reason' => 'I could not make it today.'])
            ->assertForbidden();
    }

    public function test_other_customers_cannot_see_move_or_cancel_the_booking(): void
    {
        $stranger = User::factory()->customer()->create();
        $this->actingAs($stranger);

        $this->get(route('bookings.show', $this->booking))->assertForbidden();
        $this->patch(route('bookings.update', $this->booking), ['date' => '2026-12-09', 'slot' => '14:00'])->assertForbidden();
        $this->post(route('bookings.cancel', $this->booking))->assertForbidden();
        $this->get(route('bookings.again', $this->booking))->assertForbidden();

        $this->assertSame(BookingStatus::Confirmed, $this->booking->fresh()->status);
    }

    public function test_book_again_opens_the_booking_form_filled_in_from_the_old_booking(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-08 09:00'));

        $response = $this->actingAs($this->customer)->get(route('bookings.again', $this->booking));
        $response->assertRedirect(route('bookings.create', [
            'providerProfile' => $this->provider,
            'service' => $this->service->id,
            'again' => $this->booking->id,
        ]));

        $this->actingAs($this->customer)
            ->get(route('bookings.create', ['providerProfile' => $this->provider, 'again' => $this->booking->id, 'date' => '2026-12-10']))
            ->assertSee('The kitchen sink pipe leaks at night.');
    }

    public function test_a_booking_from_an_accepted_quote_gets_its_time_from_the_customer(): void
    {
        // F5 creates the booking when the customer accepts a quote, without a time.
        $quoted = ServiceRequest::factory()->for($this->customer, 'customer')->create([
            'service_id' => $this->service->id,
            'area_name' => 'Mirpur',
            'status' => ServiceRequestStatus::Assigned,
        ]);
        $booking = Booking::factory()->unscheduled()->for($quoted)->for($this->provider, 'providerProfile')->create();
        $this->assertSame($this->customer->id, $booking->customer_id);

        $this->actingAs($this->customer);
        $this->get(route('bookings.index'))->assertSee('Time not chosen yet');
        $this->get(route('bookings.show', $booking))->assertSee('Pick a time');
        $this->get(route('bookings.edit', $booking))->assertOk()->assertSee('Confirm this time');

        $this->patch(route('bookings.update', $booking), ['date' => '2026-12-09', 'slot' => '14:00'])
            ->assertRedirect(route('bookings.show', $booking))
            ->assertSessionHas('status', 'Booked for Wednesday, 9 December at 2:00 pm.');

        $booking->refresh();
        $this->assertSame('2026-12-09 14:00', $booking->scheduled_start->format('Y-m-d H:i'));
        $this->assertSame('2026-12-09 15:00', $booking->scheduled_end->format('Y-m-d H:i'));
        $this->assertSame(BookingStatus::Confirmed, $booking->status);
        $this->assertNotContains('14:00', $this->provider->availableSlots('2026-12-09'));
    }

    public function test_the_customer_can_message_the_provider_from_the_booking(): void
    {
        $serviceRequest = $this->booking->serviceRequest;

        $this->actingAs($this->customer)->get(route('bookings.show', $this->booking))
            ->assertSee(route('conversations.store', $serviceRequest))
            ->assertSee('Message Mirpur Plumber');

        $response = $this->actingAs($this->customer)
            ->post(route('conversations.store', $serviceRequest), ['provider_id' => $this->provider->user_id]);

        $chat = Conversation::sole();
        $response->assertRedirect(route('conversations.show', $chat));
        // The booking is confirmed, so F12 shows contact details in this chat.
        $this->assertTrue($chat->contactsVisible());
    }

    public function test_the_request_page_links_to_its_booking(): void
    {
        $this->actingAs($this->customer)->get(route('requests.show', $this->booking->serviceRequest))
            ->assertSee('Booked directly')
            ->assertSee(route('bookings.show', $this->booking));
    }
}
