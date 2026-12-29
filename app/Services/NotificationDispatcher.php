<?php

namespace App\Services;

use App\Models\Notification;
use App\Models\NotificationPreference;
use App\Models\User;
use Illuminate\Support\Str;

class NotificationDispatcher
{
    /**
     * Save and deliver a notification through the user's enabled channels.
     * Channels default to in-app and email, both enabled unless the user changed a preference.
     * Only the key events in config('thikthak.notifications.email_events') are emailed.
     *
     * $url is the page it is about, as a path on this site (e.g. "/bookings/5").
     */
    public function send(User $recipient, string $eventType, string $body, ?string $url = null): array
    {
        $created = [];

        foreach (NotificationPreference::CHANNELS as $channel) {
            if (! NotificationPreference::enabledFor($recipient, $channel)) {
                continue;
            }

            if ($channel === 'email' && (blank($recipient->email) || ! Str::is(config('thikthak.notifications.email_events'), $eventType))) {
                continue;
            }

            $notification = Notification::create([
                'user_id' => $recipient->id,
                'event_type' => $eventType,
                'body' => $body,
                'url' => $url,
                'channel' => $channel,
                'sent_at' => now(),
            ]);

            $created[] = $notification;

            $notification->deliver();
        }

        return $created;
    }
}
