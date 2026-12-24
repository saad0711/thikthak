<?php

namespace Tests\Feature\Admin;

use App\Enums\BookingStatus;
use App\Enums\ModerationActionType;
use App\Enums\UserRole;
use App\Models\Booking;
use App\Models\ModerationAction;
use App\Models\Notification;
use App\Models\Service;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\MakesProviders;
use Tests\TestCase;

/**
 * F20 User Moderation. The clock is fixed at Friday 11 December 2026, 12:00.
 */
class UserModerationTest extends TestCase
{
    use MakesProviders, RefreshDatabase;

    private User $admin;

    private User $customer;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(CarbonImmutable::parse('2026-12-11 12:00'));
        $this->admin = User::factory()->admin()->create(['name' => 'Admin Rina']);
        $this->customer = User::factory()->customer()->create(['name' => 'Tanvir Hasan', 'email' => 'tanvir@example.test']);
    }

    private function moderate(User $user, array $data)
    {
        return $this->actingAs($this->admin)->post(route('admin.users.moderate', $user), $data);
    }

    public function test_an_admin_suspends_a_user_with_a_reason_and_it_is_logged(): void
    {
        $this->moderate($this->customer, ['action' => 'suspend', 'days' => 7, 'reason' => 'Abusive messages to a provider.'])
            ->assertRedirect(route('admin.users.show', $this->customer))
            ->assertSessionHas('status');

        $this->customer->refresh();
        $this->assertTrue($this->customer->isSuspended());
        $this->assertSame('2026-12-18 12:00', $this->customer->suspended_until->format('Y-m-d H:i'));
        $this->assertSame('Abusive messages to a provider.', $this->customer->moderation_reason);

        $log = ModerationAction::sole();
        $this->assertSame(ModerationActionType::Suspend, $log->action);
        $this->assertTrue($log->admin->is($this->admin));
        $this->assertTrue($log->target->is($this->customer));
        $this->assertSame('2026-12-11 12:00', $log->created_at->format('Y-m-d H:i'));

        $this->actingAs($this->admin)->get(route('admin.moderation.index'))
            ->assertSee('Admin Rina')->assertSee('Tanvir Hasan')->assertSee('Abusive messages to a provider.')->assertSee('11 Dec 2026, 12:00 pm');
    }

    public function test_a_suspended_user_cannot_log_in_and_sees_why(): void
    {
        $this->moderate($this->customer, ['action' => 'suspend', 'days' => 3, 'reason' => 'Fake bookings.']);
        auth()->logout();

        $this->post(route('login'), ['email' => 'tanvir@example.test', 'password' => 'password'])
            ->assertSessionHasErrors(['email' => 'This account is suspended until 14 December 2026, 12:00 pm. Reason: Fake bookings.']);
        $this->assertGuest();

        // The suspension ends by itself.
        $this->travelTo(CarbonImmutable::parse('2026-12-14 12:01'));
        $this->post(route('login'), ['email' => 'tanvir@example.test', 'password' => 'password'])->assertRedirect();
        $this->assertAuthenticatedAs($this->customer);
    }

    public function test_a_user_suspended_while_logged_in_is_signed_out_on_their_next_page(): void
    {
        $this->actingAs($this->customer)->get(route('customer.dashboard'))->assertOk();

        $this->customer->forceFill(['banned_at' => now(), 'moderation_reason' => 'Scam attempts.'])->save();

        $this->actingAs($this->customer)->get(route('customer.dashboard'))
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors(['email' => 'This account has been banned. Reason: Scam attempts.']);
    }

    public function test_a_suspended_provider_stops_receiving_jobs_and_goes_offline(): void
    {
        $service = Service::factory()->create();
        $provider = $this->makeProvider('Mirpur Plumber', 23.8069, 90.3687, 10, [[$service, 900]]);
        $provider->update(['is_online' => true]);
        $customer = User::factory()->customer()->create(['area' => 'Mirpur']);

        $this->get(route('providers.index', ['area' => 'Mirpur']))->assertSee('Mirpur Plumber');

        $this->moderate($provider->user, ['action' => 'ban', 'reason' => 'Took payment and never came.']);

        $this->assertFalse($provider->fresh()->is_online);
        // (The page also shows the admin's flash message, which names the provider.)
        $this->get(route('providers.index', ['area' => 'Mirpur']))->assertSee('No providers cover Mirpur yet');
        $this->actingAs($customer)->get(route('bookings.create', $provider))->assertForbidden();
        $this->actingAs($customer)->post(route('instant.store'), ['service_id' => $service->id, 'area_name' => 'Mirpur', 'description' => 'Pipe burst in the kitchen.'])
            ->assertSessionHas('error');
    }

    public function test_reinstating_lifts_a_ban_and_is_logged(): void
    {
        $this->moderate($this->customer, ['action' => 'ban', 'reason' => 'Spam.']);
        $this->moderate($this->customer, ['action' => 'reinstate', 'reason' => 'Appeal accepted.'])->assertSessionHas('status');

        $this->assertFalse($this->customer->fresh()->isSuspended());
        $this->assertSame(
            [ModerationActionType::Reinstate, ModerationActionType::Ban],
            $this->customer->moderationActions()->get()->pluck('action')->all(),
        );
    }

    public function test_every_action_needs_a_reason_and_a_suspension_needs_a_length(): void
    {
        $this->moderate($this->customer, ['action' => 'suspend', 'reason' => ''])->assertSessionHasErrors(['reason', 'days']);
        $this->moderate($this->customer, ['action' => 'suspend', 'days' => 365, 'reason' => 'Too long a suspension'])->assertSessionHasErrors('days');
        $this->moderate($this->customer, ['action' => 'delete', 'reason' => 'Not an action'])->assertSessionHasErrors('action');

        $this->assertSame(0, ModerationAction::count());
        $this->assertFalse($this->customer->fresh()->isSuspended());
    }

    public function test_actions_that_do_not_fit_the_account_state_are_refused(): void
    {
        $this->moderate($this->customer, ['action' => 'reinstate', 'reason' => 'Nothing to lift'])
            ->assertSessionHas('error', 'This account isn\'t suspended or banned.');

        $this->moderate($this->customer, ['action' => 'ban', 'reason' => 'Spam.']);
        $this->moderate($this->customer, ['action' => 'suspend', 'days' => 1, 'reason' => 'Suspend a banned user'])
            ->assertSessionHas('error');

        $this->assertSame(1, ModerationAction::count());
    }

    public function test_admins_cannot_be_moderated_and_only_admins_can_moderate(): void
    {
        $otherAdmin = User::factory()->admin()->create();
        $this->moderate($otherAdmin, ['action' => 'ban', 'reason' => 'Trying to ban an admin'])->assertForbidden();
        $this->moderate($this->admin, ['action' => 'ban', 'reason' => 'Banning myself'])->assertForbidden();

        $this->actingAs($this->customer)->post(route('admin.users.moderate', User::factory()->customer()->create()), ['action' => 'ban', 'reason' => 'Not an admin'])
            ->assertForbidden();

        $this->assertSame(0, ModerationAction::count());
    }

    public function test_the_user_list_searches_and_filters_by_status(): void
    {
        User::factory()->customer()->create(['name' => 'Farzana Akter']);
        $this->moderate($this->customer, ['action' => 'suspend', 'days' => 7, 'reason' => 'Fake bookings.']);

        $this->actingAs($this->admin)->get(route('admin.users.index', ['q' => 'Tanvir']))
            ->assertOk()->assertSee('Tanvir Hasan')->assertDontSee('Farzana Akter')->assertSee('Suspended until 18 Dec 2026');

        $this->actingAs($this->admin)->get(route('admin.users.index', ['status' => 'suspended']))
            ->assertSee('Tanvir Hasan')->assertDontSee('Farzana Akter');

        $this->actingAs($this->admin)->get(route('admin.users.show', $this->customer))
            ->assertOk()->assertSee('Moderation history')->assertSee('Reinstate account')->assertSee('Fake bookings.');
    }

    public function test_banning_a_provider_cancels_jobs_that_have_not_started_and_tells_the_customers(): void
    {
        $service = Service::factory()->create(['name' => 'Pipe leak repair']);
        $provider = $this->makeProvider('Mirpur Plumber', 23.8069, 90.3687, 10, [[$service, 900]]);
        $book = fn (string $at) => Booking::factory()->for($provider, 'providerProfile')->at(CarbonImmutable::parse($at));
        $upcoming = $book('2026-12-14 10:00')->create();
        $started = $book('2026-12-11 11:00')->inProgress()->create();
        $done = $book('2026-12-09 10:00')->completed()->create();

        $this->moderate($provider->user, ['action' => 'suspend', 'days' => 3, 'reason' => 'Late to several jobs.']);
        $this->assertSame(BookingStatus::Confirmed, $upcoming->fresh()->status);

        $this->moderate($provider->user, ['action' => 'ban', 'reason' => 'Asked customers for extra money.']);

        $upcoming->refresh();
        $this->assertSame(BookingStatus::Cancelled, $upcoming->status);
        $this->assertSame(UserRole::Admin, $upcoming->cancelled_by);
        $this->assertFalse($upcoming->is_late_cancellation);
        $this->assertSame(BookingStatus::InProgress, $started->fresh()->status);
        $this->assertSame(BookingStatus::Completed, $done->fresh()->status);

        $notice = Notification::query()->where('user_id', $upcoming->customer_id)->where('event_type', 'booking.cancelled')->firstOrFail();
        $this->assertStringContainsString('Mirpur Plumber', $notice->body);
        // The reason for the ban stays between the admin and the provider.
        $this->assertStringNotContainsString('extra money', $notice->body);
        $this->assertSame(0, Notification::query()->where('user_id', $started->customer_id)->count());

        $this->actingAs($upcoming->customer)->get(route('bookings.show', $upcoming))->assertSee('ThikThak team');
    }
}
