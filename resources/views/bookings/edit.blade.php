@extends('layouts.app')

@section('title', 'Reschedule booking')

{{-- F7: move a booking to another free slot of the same provider. --}}
@section('content')
    <nav class="text-sm text-stone-500">
        <a href="{{ route('bookings.index') }}" class="hover:text-stone-800">My bookings</a> /
        <a href="{{ route('bookings.show', $booking) }}" class="hover:text-stone-800">{{ $booking->serviceRequest->service->name }}</a> /
        <span class="text-stone-800">Reschedule</span>
    </nav>

    @if ($booking->isScheduled())
        <h1 class="page-title mt-3">Reschedule with {{ $provider->user->name }}</h1>
        <p class="mt-1 text-sm text-stone-600">Now booked for <strong>{{ $booking->timeLabel() }}</strong>. Pick a new day and time.</p>
    @else
        <h1 class="page-title mt-3">Pick a time with {{ $provider->user->name }}</h1>
        <p class="mt-1 text-sm text-stone-600">You accepted this provider's quote. Choose when they should come.</p>
    @endif

    <div class="mt-6 max-w-3xl space-y-6">
        <section class="card space-y-4">
            <h2 class="font-semibold">1. Choose a day</h2>
            @include('bookings._day-strip', [
                'dayUrl' => fn (string $day) => route('bookings.edit', ['booking' => $booking, 'date' => $day]),
            ])
        </section>

        <section class="card">
            <h2 class="font-semibold">2. Pick a new time on {{ $date->format('l, j F') }}</h2>

            @if ($slots === [])
                <p class="mt-3 text-sm text-stone-600">No free times on this day. Pick another day above.</p>
            @else
                <form method="POST" action="{{ route('bookings.update', $booking) }}" class="mt-4 space-y-5">
                    @csrf
                    @method('PATCH')
                    <input type="hidden" name="date" value="{{ $date->toDateString() }}">

                    @include('bookings._slots', [
                        'selected' => $booking->isScheduled() && $date->isSameDay($booking->scheduled_start) ? $booking->scheduled_start->format('H:i') : null,
                    ])

                    <div class="flex flex-wrap gap-3">
                        <button type="submit" class="btn-primary">{{ $booking->isScheduled() ? 'Move my booking' : 'Confirm this time' }}</button>
                        <a href="{{ route('bookings.show', $booking) }}" class="btn-secondary">Keep the current time</a>
                    </div>
                </form>
            @endif
        </section>
    </div>
@endsection
