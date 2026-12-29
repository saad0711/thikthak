<?php

namespace Tests\Feature;

use App\Enums\BookingStatus;
use App\Mail\NotificationEmail;
use App\Models\Booking;
use App\Models\Conversation;
use App\Models\ProviderProfile;
use App\Models\Service;
use App\Models\User;
use App\Models\VerificationRequest;
use App\Payments\TestGateway;
use App\Services\NotificationDispatcher;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\MakesProviders;
use Tests\TestCase;

/**
 * F11: which events create a notification, for whom, and how they reach an open page.
 */
class NotificationEventsTest extends TestCase
{
    use MakesProviders, RefreshDatabase;

    private ProviderProfile $provider;

    private User $customer;

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();
        Storage::fake('local');
        $this->provider = $this->makeProvider('Karim', 23.7465, 90.3760, 8, [[Service::factory()->create(), 1500]]);
        $this->customer = User::factory()->customer()->create();
    }

    private function events(User $user): array
    {
        return $user->appNotifications()->orderBy('id')->pluck('event_type')->all();
    }

    public function test_the_customer_hears_about_every_job_step_but_is_only_emailed_when_it_is_done(): void
    {
        $booking = Booking::factory()->for($this->provider, 'providerProfile')->at(CarbonImmutable::now()->addMinutes(5))
            ->create(['customer_id' => $this->customer->id]);

        foreach ([BookingStatus::OnTheWay, BookingStatus::Arrived, BookingStatus::InProgress, BookingStatus::Completed] as $status) {
            $booking->advanceTo($status);
        }

        $this->assertSame(['job.on_the_way', 'job.arrived', 'job.in_progress', 'job.completed'], $this->events($this->customer));
        $this->assertSame([], $this->events($this->provider->user));
        Mail::assertSent(NotificationEmail::class, 1);
    }

    public function test_both_sides_hear_about_an_online_payment_and_only_once(): void
    {
        $booking = Booking::factory()->completed(confirmed: true)->create(['customer_id' => $this->customer->id, 'provider_profile_id' => $this->provider->id]);
        $this->actingAs($this->customer)->post(route('payments.store', $booking), ['method' => 'online']);
        $fields = app(TestGateway::class)->callbackFields($booking->payments()->sole());

        // The gateway reports the same payment twice.
        $this->post(route('payments.callback', 'success'), $fields);
        $this->post(route('payments.callback', 'success'), $fields);

        $this->assertSame(['payment.received'], $this->events($this->provider->user));
        $this->assertSame(['payment.confirmed'], $this->events($this->customer));
    }

    public function test_the_provider_is_asked_to_confirm_cash(): void
    {
        $booking = Booking::factory()->completed(confirmed: true)->create(['customer_id' => $this->customer->id, 'provider_profile_id' => $this->provider->id]);

        foreach (range(1, 2) as $click) {
            $this->actingAs($this->customer)->post(route('payments.store', $booking), ['method' => 'cash']);
        }

        $this->assertSame(['payment.cash'], $this->events($this->provider->user));
    }

    public function test_messages_give_one_notification_per_chat_until_it_is_opened(): void
    {
        $booking = Booking::factory()->for($this->provider, 'providerProfile')->create();
        $customer = $booking->serviceRequest->customer;
        $chat = Conversation::create([
            'service_request_id' => $booking->service_request_id,
            'customer_id' => $customer->id,
            'provider_id' => $this->provider->user_id,
        ]);

        $chat->send($customer, 'Hello');
        $chat->send($customer, 'Are you there?');
        $this->assertSame(['message.received'], $this->events($this->provider->user));
        $this->assertSame([], $this->events($customer));

        $this->actingAs($this->provider->user)->get(route('conversations.show', $chat))->assertOk();
        $this->assertSame(0, $this->provider->user->unreadAppNotifications()->count());

        $chat->send($customer, 'One more thing');
        $this->assertSame(1, $this->provider->user->unreadAppNotifications()->count());
        Mail::assertNothingSent();
    }

    public function test_the_provider_hears_the_verification_result(): void
    {
        $admin = User::factory()->admin()->create();
        $verification = fn (string $nid) => VerificationRequest::create([
            'provider_profile_id' => $this->provider->id,
            'nid_number' => $nid,
            'nid_front_path' => 'front.jpg',
            'nid_back_path' => 'back.jpg',
            'status' => VerificationRequest::PENDING,
        ]);

        $this->actingAs($admin)->post(route('admin.verifications.reject', $verification('1234567890')), ['rejection_reason' => 'The photo is blurred.']);
        $this->actingAs($admin)->post(route('admin.verifications.approve', $verification('1234567890')));

        $this->assertSame(['verification.rejected', 'verification.approved'], $this->events($this->provider->user));
    }

    public function test_an_open_page_gets_only_its_own_new_notifications(): void
    {
        $send = fn (User $to, string $body) => app(NotificationDispatcher::class)->send($to, 'booking.created', $body, '/bookings/1');
        $send($this->customer, 'Old');
        $last = $this->actingAs($this->customer)->getJson(route('notifications.latest'))->json('last_id');

        $send($this->customer, 'New');
        $send($this->provider->user, 'Not yours');

        $this->getJson(route('notifications.latest', ['after' => $last]))
            ->assertOk()
            ->assertJsonPath('unread', 2)
            ->assertJsonCount(1, 'items')
            ->assertJsonPath('items.0.body', 'New')
            ->assertJsonPath('items.0.title', 'Booking created');

        auth()->logout();
        $this->getJson(route('notifications.latest'))->assertUnauthorized();
    }

    public function test_opening_a_notification_marks_it_read_and_goes_to_its_page(): void
    {
        app(NotificationDispatcher::class)->send($this->customer, 'booking.created', 'Booked', '/bookings/1');
        $notification = $this->customer->appNotifications()->sole();

        $this->actingAs($this->provider->user)->get(route('notifications.open', $notification))->assertForbidden();
        $this->actingAs($this->customer)->get(route('notifications.open', $notification))->assertRedirect('/bookings/1');

        $this->assertFalse($notification->fresh()->isUnread());
    }
}
