<?php

namespace Tests\Feature\Bookings;

use App\Enums\BookingStatus;
use App\Enums\ServiceRequestMode;
use App\Enums\ServiceRequestStatus;
use App\Enums\UserRole;
use App\Models\Booking;
use App\Models\ProviderProfile;
use App\Models\Service;
use App\Models\ServiceRequest;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use LogicException;
use Tests\Concerns\MakesProviders;
use Tests\TestCase;

/**
 * F15 Job Status Tracking. The clock is fixed at Saturday 5 December 2026, 08:00,
 * and the job is booked for 10:00 the same day.
 */
class JobStatusTrackingTest extends TestCase
{
    use MakesProviders, RefreshDatabase;

    private ProviderProfile $provider;

    private User $customer;

    private Booking $booking;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(CarbonImmutable::parse('2026-12-05 08:00'));

        $service = Service::factory()->create(['name' => 'Pipe leak repair']);
        $this->provider = $this->makeProvider('Mirpur Plumber', 23.8069, 90.3687, 10, [[$service, 900]]);
        $this->customer = User::factory()->customer()->create(['name' => 'Nadia Rahman']);
        $this->booking = $this->bookingAt('2026-12-05 10:00', $service);
    }

    private function bookingAt(string $start, ?Service $service = null): Booking
    {
        $request = ServiceRequest::factory()->for($this->customer, 'customer')->create([
            'service_id' => ($service ?? Service::factory()->create())->id,
            'status' => ServiceRequestStatus::Assigned,
            'request_mode' => ServiceRequestMode::Direct,
        ]);

        return Booking::factory()->for($request)->for($this->provider, 'providerProfile')
            ->at(CarbonImmutable::parse($start))->create(['agreed_price' => 900]);
    }

    private function moveTo(BookingStatus $status, array $extra = [])
    {
        return $this->actingAs($this->provider->user)
            ->patch(route('provider.bookings.status', $this->booking), ['status' => $status->value, ...$extra]);
    }

    public function test_every_new_booking_gets_a_four_digit_start_code_that_is_never_serialised(): void
    {
        $this->assertMatchesRegularExpression('/^\d{4}$/', $this->booking->start_code);
        $this->assertArrayNotHasKey('start_code', $this->booking->toArray());
    }

    public function test_the_provider_moves_the_job_through_every_step_and_the_customer_sees_the_timeline(): void
    {
        $this->moveTo(BookingStatus::OnTheWay, ['note' => 'Leaving Mirpur now'])
            ->assertRedirect(route('provider.bookings.show', $this->booking));
        $this->moveTo(BookingStatus::Arrived)->assertSessionHas('status', 'Status updated to Arrived.');
        $this->moveTo(BookingStatus::InProgress, ['start_code' => $this->booking->start_code])->assertSessionHasNoErrors();
        $this->moveTo(BookingStatus::Completed)->assertSessionHas('status', 'Marked as done. The customer can now pay ৳900.');

        $this->booking->refresh();
        $this->assertSame(BookingStatus::Completed, $this->booking->status);
        $this->assertNotNull($this->booking->completed_at);
        $this->assertSame(ServiceRequestStatus::Completed, $this->booking->serviceRequest->status);
        $this->assertSame(
            ['on_the_way', 'arrived', 'in_progress', 'completed'],
            $this->booking->statusUpdates->map(fn ($update) => $update->status->value)->all(),
        );

        $this->actingAs($this->customer)->get(route('bookings.show', $this->booking))
            ->assertOk()
            ->assertSeeInOrder(['Booked', 'On the way', 'Leaving Mirpur now', 'Arrived', 'In progress', 'Completed'])
            ->assertSee('Confirm the job is done');
    }

    public function test_a_step_cannot_be_skipped_or_repeated(): void
    {
        $this->moveTo(BookingStatus::Arrived)->assertSessionHas('error', 'The job can only move to the next step.');
        $this->moveTo(BookingStatus::Completed)->assertSessionHas('error');

        $this->moveTo(BookingStatus::OnTheWay);
        $this->moveTo(BookingStatus::OnTheWay)->assertSessionHas('error');

        $this->assertSame(BookingStatus::OnTheWay, $this->booking->fresh()->status);
        $this->assertCount(1, $this->booking->fresh()->statusUpdates);
    }

    public function test_starting_the_job_needs_the_customers_start_code(): void
    {
        $this->moveTo(BookingStatus::OnTheWay);
        $this->moveTo(BookingStatus::Arrived);

        $this->moveTo(BookingStatus::InProgress)->assertSessionHasErrors('start_code');
        $this->moveTo(BookingStatus::InProgress, ['start_code' => '12'])->assertSessionHasErrors('start_code');

        $wrong = $this->booking->start_code === '0000' ? '1111' : '0000';
        $this->moveTo(BookingStatus::InProgress, ['start_code' => $wrong])->assertSessionHasErrors('start_code');
        $this->assertSame(BookingStatus::Arrived, $this->booking->fresh()->status);

        $this->moveTo(BookingStatus::InProgress, ['start_code' => $this->booking->start_code])->assertSessionHasNoErrors();
        $this->assertSame(BookingStatus::InProgress, $this->booking->fresh()->status);
    }

    public function test_the_provider_can_set_off_only_on_the_day_of_the_job(): void
    {
        $tomorrow = $this->bookingAt('2026-12-06 09:00');
        $this->actingAs($this->provider->user)
            ->patch(route('provider.bookings.status', $tomorrow), ['status' => 'on_the_way'])
            ->assertSessionHas('error');
        $this->assertSame(BookingStatus::Confirmed, $tomorrow->fresh()->status);

        // Boundary: from midnight on the day of the job it is allowed.
        $this->travelTo(CarbonImmutable::parse('2026-12-06 00:00'));
        $this->actingAs($this->provider->user)
            ->patch(route('provider.bookings.status', $tomorrow), ['status' => 'on_the_way'])
            ->assertSessionHasNoErrors();
        $this->assertSame(BookingStatus::OnTheWay, $tomorrow->fresh()->status);
    }

    public function test_only_the_booked_provider_can_update_the_job(): void
    {
        $other = $this->makeProvider('Other Plumber', 23.8, 90.36, 10);

        $this->actingAs($other->user)->patch(route('provider.bookings.status', $this->booking), ['status' => 'on_the_way'])->assertForbidden();
        $this->actingAs($other->user)->get(route('provider.bookings.show', $this->booking))->assertForbidden();
        $this->actingAs($this->customer)->patch(route('provider.bookings.status', $this->booking), ['status' => 'on_the_way'])->assertForbidden();

        $this->assertSame(BookingStatus::Confirmed, $this->booking->fresh()->status);
    }

    public function test_only_the_customer_sees_the_start_code(): void
    {
        $code = $this->booking->start_code;

        $this->actingAs($this->customer)->get(route('bookings.show', $this->booking))
            ->assertSee('Your start code')->assertSee($code);

        $this->actingAs($this->provider->user)->get(route('provider.bookings.show', $this->booking))
            ->assertOk()->assertSee('Next step: On the way')->assertDontSee('Your start code');
    }

    public function test_a_job_cannot_be_rescheduled_once_the_provider_has_set_off(): void
    {
        $later = $this->bookingAt('2026-12-07 10:00');
        $this->assertTrue($later->canBeRescheduled());

        $this->travelTo(CarbonImmutable::parse('2026-12-07 08:00'));
        $later->advanceTo(BookingStatus::OnTheWay);

        $this->assertFalse($later->fresh()->canBeRescheduled());
    }

    public function test_the_customer_confirms_a_completed_job_once(): void
    {
        $this->actingAs($this->customer)->post(route('bookings.confirm', $this->booking))
            ->assertSessionHas('error', 'Only a completed job can be confirmed, and only once.');

        $done = Booking::factory()->for($this->provider, 'providerProfile')->for($this->customer, 'customer')->completed()->create();

        $this->actingAs($this->provider->user)->post(route('bookings.confirm', $done))->assertForbidden();
        $this->actingAs($this->customer)->post(route('bookings.confirm', $done))->assertSessionHas('status');
        $this->assertNotNull($done->fresh()->customer_confirmed_at);

        $this->actingAs($this->customer)->post(route('bookings.confirm', $done))->assertSessionHas('error');
    }

    public function test_a_completed_job_confirms_itself_after_24_hours_only_once(): void
    {
        $done = Booking::factory()->for($this->provider, 'providerProfile')->completed()->create();

        // Boundary: 1 minute short of 24 hours is not yet confirmed.
        $this->travel(24 * 60 - 1)->minutes();
        $this->artisan('bookings:auto-confirm')->assertSuccessful();
        $this->assertNull($done->fresh()->customer_confirmed_at);

        $this->travel(1)->minutes();
        $this->artisan('bookings:auto-confirm')->expectsOutput('Auto-confirmed 1 job(s).')->assertSuccessful();
        $confirmedAt = $done->fresh()->customer_confirmed_at;
        $this->assertNotNull($confirmedAt);

        $this->travel(1)->hours();
        $this->artisan('bookings:auto-confirm')->expectsOutput('Auto-confirmed 0 job(s).');
        $this->assertTrue($confirmedAt->equalTo($done->fresh()->customer_confirmed_at));
    }

    public function test_the_auto_confirm_command_is_scheduled_hourly(): void
    {
        $this->artisan('schedule:list')->expectsOutputToContain('bookings:auto-confirm');
    }

    public function test_a_job_in_progress_cannot_be_cancelled_even_before_its_booked_time(): void
    {
        // The provider arrives early: it is 08:00 and the job is booked for 10:00.
        $this->moveTo(BookingStatus::OnTheWay);
        $this->moveTo(BookingStatus::Arrived);
        $this->assertTrue($this->booking->fresh()->canBeCancelled(), 'Arrived, not started: still cancellable.');

        $this->moveTo(BookingStatus::InProgress, ['start_code' => $this->booking->start_code]);
        $started = $this->booking->fresh();
        $this->assertTrue($started->scheduled_start->isFuture());
        $this->assertFalse($started->canBeCancelled());

        $this->actingAs($this->customer)->get(route('bookings.show', $started))->assertOk()->assertDontSee('Cancel this booking');
        $this->actingAs($this->customer)->post(route('bookings.cancel', $started))->assertForbidden();
        $this->actingAs($this->provider->user)
            ->post(route('provider.bookings.cancel', $started), ['cancel_reason' => 'Changed my mind'])->assertForbidden();

        $this->assertSame(BookingStatus::InProgress, $this->booking->fresh()->status);
    }

    public function test_after_five_wrong_start_codes_the_provider_has_to_wait(): void
    {
        $this->moveTo(BookingStatus::OnTheWay);
        $this->moveTo(BookingStatus::Arrived);
        $right = ['start_code' => $this->booking->start_code];
        $wrong = ['start_code' => $this->booking->start_code === '0000' ? '1111' : '0000'];

        foreach (range(1, 5) as $try) {
            $this->moveTo(BookingStatus::InProgress, $wrong)
                ->assertSessionHasErrors(['start_code' => 'That start code is not right. Ask the customer for the 4-digit code on their booking page.']);
        }

        // Now even the right code is refused, so guessing on doesn't help.
        $this->moveTo(BookingStatus::InProgress, $right)
            ->assertSessionHasErrors(['start_code' => 'Too many wrong start codes. Try again in 15 minutes.']);
        $this->assertSame(BookingStatus::Arrived, $this->booking->fresh()->status);

        $this->travel(15)->minutes();
        $this->moveTo(BookingStatus::InProgress, $right)->assertSessionHasNoErrors();
        $this->assertSame(BookingStatus::InProgress, $this->booking->fresh()->status);
    }

    public function test_the_right_start_code_works_on_the_fifth_try(): void
    {
        $this->moveTo(BookingStatus::OnTheWay);
        $this->moveTo(BookingStatus::Arrived);
        $wrong = $this->booking->start_code === '0000' ? '1111' : '0000';

        foreach (range(1, 4) as $try) {
            $this->moveTo(BookingStatus::InProgress, ['start_code' => $wrong]);
        }

        $this->moveTo(BookingStatus::InProgress, ['start_code' => $this->booking->start_code])->assertSessionHasNoErrors();
        $this->assertSame(BookingStatus::InProgress, $this->booking->fresh()->status);
    }

    public function test_a_job_cancelled_a_moment_earlier_does_not_become_active_again(): void
    {
        // Both sides loaded the booking before either saved it.
        $providersCopy = Booking::findOrFail($this->booking->id);
        Booking::findOrFail($this->booking->id)->cancel(UserRole::Customer);

        try {
            $providersCopy->advanceTo(BookingStatus::OnTheWay);
            $this->fail('A cancelled job must not move on.');
        } catch (LogicException $e) {
            $this->assertSame('This booking has been cancelled.', $e->getMessage());
        }

        $this->assertSame(BookingStatus::Cancelled, $this->booking->fresh()->status);
        $this->assertCount(0, $this->booking->fresh()->statusUpdates);
    }

    public function test_a_job_started_a_moment_earlier_cannot_be_cancelled(): void
    {
        $this->booking->advanceTo(BookingStatus::OnTheWay);
        $this->booking->advanceTo(BookingStatus::Arrived);
        $customersCopy = Booking::findOrFail($this->booking->id);
        $this->booking->advanceTo(BookingStatus::InProgress);

        try {
            $customersCopy->cancel(UserRole::Customer);
            $this->fail('A started job must not be cancelled.');
        } catch (LogicException) {
            $this->assertSame(BookingStatus::InProgress, $this->booking->fresh()->status);
        }
    }
}
