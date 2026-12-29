<?php

namespace App\Http\Controllers;

use App\Http\Requests\UpdateNotificationPreferencesRequest;
use App\Models\NotificationPreference;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class NotificationPreferenceController extends Controller
{
    public function edit(): View
    {
        $user = auth()->user();
        $saved = $user->notificationPreferences()->pluck('enabled', 'channel');

        $preferences = [
            'in_app' => (bool) ($saved['in_app'] ?? true),
            'email' => (bool) ($saved['email'] ?? true),
        ];

        return view('notifications.preferences', compact('preferences'));
    }

    public function update(UpdateNotificationPreferencesRequest $request): RedirectResponse
    {
        $user = $request->user();

        foreach (NotificationPreference::CHANNELS as $channel) {
            $preference = NotificationPreference::firstOrNew([
                'user_id' => $user->id,
                'channel' => $channel,
            ]);
            $preference->setEnabled((bool) $request->validated($channel));
        }

        return back()->with('status', 'Notification preferences updated.');
    }
}
