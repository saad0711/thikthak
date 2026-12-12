@extends('layouts.app')

@section('title', 'My bookings')

{{-- F7: the customer's upcoming and past bookings, with "book again" on past ones. --}}
@section('content')
    <div class="flex flex-wrap items-center justify-between gap-4">
        <h1 class="page-title">My bookings</h1>
        <a href="{{ route('providers.index') }}" class="btn-primary">Find a provider</a>
    </div>

    <nav class="mt-6 flex gap-2 text-sm" aria-label="Upcoming or past bookings">
        @foreach (['upcoming' => 'Upcoming ('.$upcomingCount.')', 'past' => 'Past ('.$pastCount.')'] as $key => $label)
            <a href="{{ route('bookings.index', $key === 'past' ? ['tab' => 'past'] : []) }}"
               @class(['rounded-full px-3 py-1', 'bg-teal-700 text-white' => $tab === $key, 'border border-stone-300 bg-white text-stone-700 hover:bg-stone-100' => $tab !== $key])>{{ $label }}</a>
        @endforeach
    </nav>

    <div class="mt-4 space-y-3">
        @forelse ($bookings as $booking)
            <article class="card flex flex-wrap items-center justify-between gap-3 p-4">
                <a href="{{ route('bookings.show', $booking) }}" class="min-w-0 flex-1 hover:text-teal-700">
                    <span class="block font-medium text-stone-900">{{ $booking->serviceRequest->service->name }} with {{ $booking->providerProfile->user->name }}</span>
                    <span class="block text-xs text-stone-500">{{ $booking->timeLabel() }} · {{ $booking->serviceRequest->area_name }} · {{ $booking->priceLabel() }}</span>
                </a>
                <div class="flex flex-wrap items-center gap-2">
                    @if ($booking->is_late_cancellation)
                        <span class="rounded-full bg-amber-100 px-2.5 py-0.5 text-xs font-medium text-amber-800">Late cancellation</span>
                    @endif
                    <x-status-badge :status="$booking->status" />
                    @if ($tab === 'past')
                        <a href="{{ route('bookings.again', $booking) }}" class="btn-secondary px-3 py-1.5 text-xs">Book again</a>
                    @endif
                </div>
            </article>
        @empty
            <div class="card text-center text-sm text-stone-600">
                @if ($tab === 'past')
                    No past bookings yet.
                @else
                    No upcoming bookings. <a href="{{ route('providers.index') }}" class="link">Find a provider near you</a>.
                @endif
            </div>
        @endforelse
    </div>

    <div class="mt-6">{{ $bookings->links() }}</div>
@endsection
