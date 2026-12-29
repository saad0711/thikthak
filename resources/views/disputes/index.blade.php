@extends('layouts.app')

@section('title', 'My Disputes')

{{-- F19: Disputes raised by or involving the current customer or provider. --}}
@section('content')
    <div class="flex flex-wrap items-end justify-between gap-4">
        <div>
            <h1 class="page-title">Disputes &amp; Complaints</h1>
            <p class="mt-1 text-sm text-stone-600">
                Track complaints raised on your bookings. You can open a dispute from any booking page within {{ config('thikthak.disputes.window_days') }} days.
            </p>
        </div>
    </div>

    <div class="mt-5 flex flex-wrap gap-2 text-sm">
        <a href="{{ route('disputes.index') }}"
           class="rounded-full px-3.5 py-1.5 font-medium transition {{ $currentStatus === null ? 'bg-teal-700 text-white' : 'border border-stone-200 bg-white text-stone-700 hover:bg-stone-100' }}">
            All
        </a>
        @foreach (\App\Enums\DisputeStatus::cases() as $status)
            <a href="{{ route('disputes.index', ['status' => $status->value]) }}"
               class="rounded-full px-3.5 py-1.5 font-medium transition {{ $currentStatus === $status ? 'bg-teal-700 text-white' : 'border border-stone-200 bg-white text-stone-700 hover:bg-stone-100' }}">
                {{ $status->label() }}
            </a>
        @endforeach
    </div>

    <div class="mt-6 space-y-4">
        @forelse ($disputes as $dispute)
            @php($booking = $dispute->booking)
            <article class="card flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
                <div class="space-y-1.5">
                    <div class="flex flex-wrap items-center gap-2">
                        <span class="text-xs font-semibold text-stone-500">Dispute #{{ $dispute->id }}</span>
                        <x-status-badge :status="$dispute->status" />
                        @if ($dispute->isActive())
                            <span class="rounded-full bg-rose-100 px-2.5 py-0.5 text-xs font-medium text-rose-800">Payout frozen</span>
                        @endif
                    </div>

                    <h2 class="text-base font-semibold text-stone-900">
                        <a href="{{ route('disputes.show', $dispute) }}" class="hover:text-teal-700">
                            Booking #{{ $booking->id }} · {{ $booking->serviceRequest->service->name }}
                        </a>
                    </h2>

                    <p class="line-clamp-2 text-sm text-stone-600">{{ $dispute->reason }}</p>

                    <div class="flex flex-wrap gap-x-4 gap-y-1 text-xs text-stone-500">
                        <span>Raised by: <strong class="text-stone-700">{{ $dispute->raiser->name }}</strong></span>
                        <span>Opened: <strong class="text-stone-700">{{ $dispute->opened_at->format('j M Y, g:i a') }}</strong></span>
                        @if ($dispute->resolution_action)
                            <span>Outcome: <strong class="text-stone-800">{{ $dispute->resolutionSummary() }}</strong></span>
                        @endif
                    </div>
                </div>

                <div class="shrink-0">
                    <a href="{{ route('disputes.show', $dispute) }}" class="btn-secondary text-xs">View ticket</a>
                </div>
            </article>
        @empty
            <div class="card py-10 text-center text-sm text-stone-600">
                No disputes found for this filter.
            </div>
        @endforelse
    </div>

    <div class="mt-6">{{ $disputes->links() }}</div>
@endsection
