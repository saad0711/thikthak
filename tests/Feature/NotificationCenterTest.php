<?php

namespace Tests\Feature;

use App\Events\NotificationCreated;
use App\Mail\NotificationEmail;
use App\Models\Notification;
use App\Models\NotificationPreference;
use App\Models\User;
use App\Services\NotificationDispatcher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class NotificationCenterTest extends TestCase
{
    use RefreshDatabase;

    public function test_notification_is_saved_for_both_enabled_channels(): void
    {
        Mail::fake();
        Event::fake([NotificationCreated::class]);
        $user = User::factory()->create();

        app(NotificationDispatcher::class)->send($user, 'booking.confirmed', 'Your booking is confirmed.');

        $this->assertDatabaseHas('app_notifications', [
            'user_id' => $user->id,
            'event_type' => 'booking.confirmed',
            'channel' => 'in_app',
        ]);
        $this->assertDatabaseHas('app_notifications', [
            'user_id' => $user->id,
            'event_type' => 'booking.confirmed',
            'channel' => 'email',
        ]);
        Mail::assertSent(NotificationEmail::class);
        Event::assertDispatched(NotificationCreated::class);
    }

    public function test_disabled_email_preference_prevents_email_delivery(): void
    {
        Mail::fake();
        $user = User::factory()->create();
        NotificationPreference::create([
            'user_id' => $user->id,
            'channel' => 'email',
            'enabled' => false,
        ]);

        app(NotificationDispatcher::class)->send($user, 'quote.received', 'A quote arrived.');

        $this->assertDatabaseHas('app_notifications', [
            'user_id' => $user->id,
            'channel' => 'in_app',
        ]);
        $this->assertDatabaseMissing('app_notifications', [
            'user_id' => $user->id,
            'channel' => 'email',
        ]);
        Mail::assertNothingSent();
    }

    public function test_user_can_mark_own_in_app_notification_as_read(): void
    {
        $user = User::factory()->create();
        $notification = Notification::create([
            'user_id' => $user->id,
            'event_type' => 'booking.confirmed',
            'body' => 'Booking confirmed.',
            'channel' => 'in_app',
            'sent_at' => now(),
        ]);

        $notification->markRead();

        $this->assertNotNull($notification->fresh()->read_at);
    }
}
