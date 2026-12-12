<?php

namespace App\Services;

use App\Models\Notification;
use App\Models\NotificationPreference;
use App\Models\User;

class NotificationDispatcher
{
    /**
     * Save and deliver a notification through the user's enabled channels.
     * Channels default to in-app and email, both enabled unless the user changed a preference.
     */
    public function send(User $recipient, string $eventType, string $body): array
    {
        $created = [];

        foreach (NotificationPreference::CHANNELS as $channel) {
            if (! NotificationPreference::enabledFor($recipient, $channel)) {
                continue;
            }

            if ($channel === 'email' && blank($recipient->email)) {
                continue;
            }

            $notification = Notification::create([
                'user_id' => $recipient->id,
                'event_type' => $eventType,
                'body' => $body,
                'channel' => $channel,
                'sent_at' => now(),
            ]);

            $created[] = $notification;

            $notification->deliver();
        }

        return $created;
    }
}
