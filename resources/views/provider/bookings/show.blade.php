@extends('layouts.app')

@section('title', 'Job for '.$booking->serviceRequest->customer->name)

{{-- F15: one job for the provider, its timeline and the next status step. --}}
@section('content')
    @php($serviceRequest = $booking->serviceRequest)
    @php($next = $booking->nextJobStatus())

    <nav class="text-sm text-stone-500">
        <a href="{{ route('provider.bookings.index') }}" class="hover:text-stone-800">Bookings</a> /
        <span class="text-stone-800">{{ $serviceRequest->service->name }}</span>
    </nav>

    <div class="mt-3 flex flex-wrap items-start justify-between gap-4">
        <div>
            <h1 class="page-title">{{ $serviceRequest->service->name }} for {{ $serviceRequest->customer->name }}</h1>
            <p class="mt-1 text-sm text-stone-600">{{ $booking->timeLabel() }} · {{ $serviceRequest->area_name }} · {{ $booking->priceLabel() }}</p>
        </div>
        <x-status-badge :status="$booking->status" class="text-sm" />
    </div>

    <div class="mt-6 grid gap-6 lg:grid-cols-3">
        <div class="space-y-6 lg:col-span-2">
            <section class="card">
                <h2 class="font-semibold">The job</h2>
                <p class="mt-2 whitespace-pre-line text-sm text-stone-700">{{ $serviceRequest->description }}</p>
            </section>

            <section class="card">
                <h2 class="font-semibold">Timeline</h2>
                <ol class="mt-4 space-y-3 border-l-2 border-teal-200 pl-4">
                    @foreach ($booking->timeline() as $step)
                        <li>
                            <p class="text-sm font-medium text-stone-900">{{ $step['label'] }}</p>
                            <p class="text-xs text-stone-500">{{ $step['at']->format('j M Y, g:i a') }}</p>
                            @if ($step['note'])
                                <p class="mt-0.5 text-sm text-stone-700">"{{ $step['note'] }}"</p>
                            @endif
                        </li>
                    @endforeach
                </ol>
            </section>
        </div>

        <aside class="space-y-6">
            @if ($next)
                <form method="POST" action="{{ route('provider.bookings.status', $booking) }}" class="card space-y-3">
                    @csrf
                    @method('PATCH')
                    <input type="hidden" name="status" value="{{ $next->value }}">

                    <h2 class="font-semibold">Next step: {{ $next->label() }}</h2>

                    @if ($next === \App\Enums\BookingStatus::InProgress)
                        <p class="text-sm text-stone-600">Ask {{ $serviceRequest->customer->name }} for the 4-digit start code on their booking page. It shows you are on site.</p>
                        <x-input label="Start code" name="start_code" inputmode="numeric" pattern="[0-9]{4}" maxlength="4" autocomplete="off" required />
                    @elseif ($next === \App\Enums\BookingStatus::Completed)
                        <p class="text-sm text-stone-600">The customer can then pay {{ $booking->payableLabel() }} and confirm the job is done.</p>
                    @endif

                    <x-textarea label="Note for the customer (optional)" name="note" rows="2" maxlength="500" />

                    <button type="submit" class="btn-primary w-full">
                        {{ $next === \App\Enums\BookingStatus::InProgress ? 'Start the job' : ($next === \App\Enums\BookingStatus::Completed ? 'Mark job done' : 'I\'m '.strtolower($next->label())) }}
                    </button>
                </form>
            @elseif (in_array($booking->status, [\App\Enums\BookingStatus::Confirmed, \App\Enums\BookingStatus::Rescheduled], true))
                <p class="card text-sm text-stone-600">
                    {{ $booking->isScheduled() ? 'You can set off on the day of the job, '.$booking->scheduled_start->format('l j M').'.' : 'The customer hasn\'t picked a time yet.' }}
                </p>
            @elseif ($booking->status === \App\Enums\BookingStatus::Completed)
                <p class="card text-sm text-stone-600">
                    Done on {{ $booking->completed_at?->format('j M Y, g:i a') ?? '—' }}.
                    {{ $booking->customer_confirmed_at ? 'Confirmed by the customer.' : 'Waiting for the customer to confirm.' }}
                </p>
            @endif

            @include('conversations.partials.start', [
                'label' => 'Message '.$serviceRequest->customer->name,
                'buttonClass' => 'btn-secondary w-full',
            ])

            {{-- F19: Dispute & complaint resolution --}}
            @if ($openDispute = $booking->openDispute())
                <section class="card border-rose-200 bg-rose-50/60 text-sm">
                    <h2 class="font-semibold text-rose-900">Dispute #{{ $openDispute->id }} ({{ $openDispute->status->label() }})</h2>
                    <p class="mt-1 text-xs text-rose-800">Payout for this job is frozen until an admin resolves the dispute.</p>
                    <a href="{{ route('disputes.show', $openDispute) }}" class="link mt-2 inline-block text-xs">View dispute &amp; upload evidence &rarr;</a>
                </section>
            @elseif ($booking->canRaiseDisputeBy(auth()->user()))
                <a href="{{ route('bookings.disputes.create', $booking) }}" class="btn-secondary w-full text-rose-700 hover:bg-rose-50">
                    Raise a dispute
                </a>
            @endif
        </aside>
    </div>
@endsection
