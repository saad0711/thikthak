@extends('layouts.app')

@section('title', 'Moderation log')

{{-- F20: every moderation action with the admin who took it and when. --}}
@section('content')
    <div class="flex flex-wrap items-end justify-between gap-4">
        <div>
            <h1 class="page-title">Moderation log</h1>
            <p class="mt-1 text-sm text-stone-600">Every suspension, ban, reinstatement and review decision, with the admin and the time.</p>
        </div>
        <a href="{{ route('admin.users.index') }}" class="btn-secondary">Users</a>
    </div>

    <div class="card mt-6 overflow-x-auto p-0">
        <table class="w-full min-w-[720px] text-sm">
            <thead class="bg-stone-50 text-left text-xs uppercase tracking-wide text-stone-500">
                <tr>
                    <th class="px-4 py-3 font-medium">When</th>
                    <th class="px-4 py-3 font-medium">Admin</th>
                    <th class="px-4 py-3 font-medium">Action</th>
                    <th class="px-4 py-3 font-medium">User</th>
                    <th class="px-4 py-3 font-medium">Reason</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-stone-100">
                @forelse ($actions as $action)
                    <tr>
                        <td class="whitespace-nowrap px-4 py-3 text-stone-600">{{ $action->created_at->format('j M Y, g:i a') }}</td>
                        <td class="px-4 py-3">{{ $action->admin?->name ?? 'A removed admin' }}</td>
                        <td class="px-4 py-3">
                            <span class="inline-flex rounded-full px-2.5 py-0.5 text-xs font-medium {{ $action->action->badgeClasses() }}">{{ $action->action->label() }}</span>
                            @if ($action->review)
                                <span class="block text-xs text-stone-500">review #{{ $action->review_id }} of {{ $action->review->providerProfile->user->name }}</span>
                            @endif
                            @if ($action->suspended_until)
                                <span class="block text-xs text-stone-500">until {{ $action->suspended_until->format('j M Y') }}</span>
                            @endif
                        </td>
                        <td class="px-4 py-3"><a href="{{ route('admin.users.show', $action->target) }}" class="link">{{ $action->target->name }}</a></td>
                        <td class="px-4 py-3 text-stone-700">{{ $action->reason }}</td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="px-4 py-8 text-center text-stone-600">No moderation actions yet.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div class="mt-6">{{ $actions->links() }}</div>

    <section class="card mt-6 text-sm">
        <h2 class="font-semibold">Reported reviews</h2>
        <p class="mt-1 text-stone-600">
            Reviews that people report wait for an admin to keep or hide them. Each decision is logged above.
        </p>
        <a href="{{ route('admin.reviews.index') }}" class="link mt-2 inline-block">Go to reviews</a>
    </section>
@endsection
