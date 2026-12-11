@extends('layouts.app')

@section('content')
<div class="mx-auto max-w-4xl px-4 py-8">
    <div class="mb-6 flex items-center justify-between gap-4">
        <div>
            <h1 class="text-2xl font-semibold">Notifications</h1>
            <p class="text-sm text-gray-600">You have {{ $unreadCount }} unread in-app notifications.</p>
        </div>
        @if ($unreadCount > 0)
            <form method="POST" action="{{ route('notifications.read-all') }}">
                @csrf
                <button class="rounded bg-gray-800 px-3 py-2 text-sm text-white">Mark all as read</button>
            </form>
        @endif
    </div>

    @if (session('status'))
        <p class="mb-4 rounded bg-green-50 p-3 text-green-800">{{ session('status') }}</p>
    @endif

    <div id="notification-list" data-notification-list class="space-y-3">
        @forelse ($notifications as $notification)
            <article class="rounded-lg border p-4 {{ $notification->read_at ? 'bg-white' : 'border-blue-300 bg-blue-50' }}">
                <div class="flex items-start justify-between gap-4">
                    <div>
                        <p class="font-medium">{{ str($notification->event_type)->replace('.', ' ')->headline() }}</p>
                        <p class="mt-1 text-sm">{{ $notification->body }}</p>
                        <p class="mt-2 text-xs text-gray-500">{{ $notification->sent_at?->format('d M Y, h:i A') }}</p>
                    </div>
                    @if (! $notification->read_at)
                        <form method="POST" action="{{ route('notifications.read', $notification) }}">
                            @csrf
                            <button class="text-sm text-blue-700 underline">Mark read</button>
                        </form>
                    @else
                        <span class="text-xs text-gray-500">Read</span>
                    @endif
                </div>
            </article>
        @empty
            <p class="rounded-lg border bg-white p-6 text-gray-600">You have no notifications yet.</p>
        @endforelse
    </div>

    <div class="mt-6">{{ $notifications->links() }}</div>
</div>
@endsection
