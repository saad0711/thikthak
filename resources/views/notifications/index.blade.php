@extends('layouts.app')

@section('title', 'Notifications')

{{-- F11: the notification center. --}}
@section('content')
    <div class="mx-auto max-w-3xl">
        <div class="flex flex-wrap items-end justify-between gap-4">
            <div>
                <h1 class="page-title">Notifications</h1>
                <p class="mt-1 text-sm text-stone-600">{{ $unreadCount === 0 ? 'You\'re all caught up.' : $unreadCount.' unread' }}</p>
            </div>
            <div class="flex flex-wrap items-center gap-3">
                <a href="{{ route('notification-preferences.edit') }}" class="link text-sm">Settings</a>
                @if ($unreadCount > 0)
                    <form method="POST" action="{{ route('notifications.read-all') }}">
                        @csrf
                        <button type="submit" class="btn-secondary">Mark all as read</button>
                    </form>
                @endif
            </div>
        </div>

        <ul class="mt-6 space-y-3">
            @forelse ($notifications as $notification)
                <li @class(['card flex flex-wrap items-start justify-between gap-4 p-4', 'border-teal-300 bg-teal-50/60' => $notification->isUnread()])>
                    <div class="min-w-0 flex-1 text-sm">
                        <p class="font-semibold">
                            @if ($notification->url)
                                <a href="{{ route('notifications.open', $notification) }}" class="hover:underline">{{ $notification->title() }}</a>
                            @else
                                {{ $notification->title() }}
                            @endif
                        </p>
                        <p class="mt-1 break-words text-stone-700">{{ $notification->body }}</p>
                        <p class="mt-1 text-xs text-stone-500">{{ $notification->sent_at->format('j M Y, g:i a') }}</p>
                    </div>
                    @if ($notification->isUnread())
                        <form method="POST" action="{{ route('notifications.read', $notification) }}">
                            @csrf
                            <button type="submit" class="link cursor-pointer text-xs">Mark as read</button>
                        </form>
                    @endif
                </li>
            @empty
                <li class="card text-sm text-stone-600">Nothing yet. Updates about your bookings, payments and messages will appear here.</li>
            @endforelse
        </ul>

        <div class="mt-6">{{ $notifications->links() }}</div>
    </div>
@endsection
