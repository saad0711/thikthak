<?php

namespace App\Http\Controllers;

use App\Models\Notification;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class NotificationController extends Controller
{
    public function index(): View
    {
        $user = auth()->user();

        $notifications = Notification::query()
            ->where('user_id', $user->id)
            ->where('channel', 'in_app')
            ->latest('id')
            ->paginate(20);

        $unreadCount = Notification::query()
            ->where('user_id', $user->id)
            ->where('channel', 'in_app')
            ->whereNull('read_at')
            ->count();

        return view('notifications.index', compact('notifications', 'unreadCount'));
    }

    // Called by every open page every few seconds. Returns only what is newer than ?after=ID.
    public function latest(Request $request): JsonResponse
    {
        $mine = fn () => $request->user()->appNotifications();
        $after = $request->integer('after');

        return response()->json([
            'unread' => $mine()->whereNull('read_at')->count(),
            'last_id' => max($after, (int) $mine()->max('id')),
            'items' => $mine()->whereNull('read_at')->where('id', '>', $after)->orderBy('id')->limit(5)->get()
                ->map(fn (Notification $notification) => [
                    'title' => $notification->title(),
                    'body' => $notification->body,
                    'url' => route('notifications.open', $notification, false),
                ]),
        ]);
    }

    // Mark it as read and go to the page it is about.
    public function open(Notification $notification): RedirectResponse
    {
        abort_unless((int) $notification->user_id === (int) auth()->id(), 403);
        abort_unless($notification->channel === 'in_app', 404);

        $notification->markRead();

        return $notification->url ? redirect()->to($notification->url) : redirect()->route('notifications.index');
    }

    public function markRead(Notification $notification): RedirectResponse
    {
        abort_unless((int) $notification->user_id === (int) auth()->id(), 403);
        abort_unless($notification->channel === 'in_app', 404);

        $notification->markRead();

        return back()->with('status', 'Notification marked as read.');
    }

    public function markAllRead(): RedirectResponse
    {
        Notification::query()
            ->where('user_id', auth()->id())
            ->where('channel', 'in_app')
            ->whereNull('read_at')
            ->update(['read_at' => now()]);

        return back()->with('status', 'All notifications marked as read.');
    }
}
