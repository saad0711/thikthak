@extends('layouts.app')

@section('title', 'Bookings')

{{-- F7, provider side: appointments customers booked in your slots. --}}
@section('content')
    <div class="flex flex-wrap items-end justify-between gap-4">
        <div>
            <h1 class="page-title">Bookings</h1>
            <p class="mt-1 text-sm text-stone-600">Appointments customers booked in your free slots.</p>
        </div>
        <a href="{{ route('provider.schedule.week') }}" class="btn-secondary">Week calendar</a>
    </div>

    <section class="card mt-6 flex flex-wrap items-center justify-between gap-4">
        <div>
            <h2 class="font-semibold">Reliability score</h2>
            <p class="mt-1 text-sm text-stone-600">The share of your bookings you didn't cancel. Customer cancellations don't count against you. Matching (F18) prefers reliable providers.</p>
        </div>
        <p @class([
            'text-3xl font-semibold',
            'text-emerald-700' => $reliability >= 90,
            'text-amber-700' => $reliability >= 70 && $reliability < 90,
            'text-rose-700' => $reliability < 70,
        ])>{{ rtrim(rtrim(number_format($reliability, 1), '0'), '.') }}%</p>
    </section>

    <nav class="mt-6 flex gap-2 text-sm" aria-label="Upcoming or past bookings">
        @foreach (['upcoming' => 'Upcoming ('.$upcomingCount.')', 'past' => 'Past ('.$pastCount.')'] as $key => $label)
            <a href="{{ route('provider.bookings.index', $key === 'past' ? ['tab' => 'past'] : []) }}"
               @class(['rounded-full px-3 py-1', 'bg-teal-700 text-white' => $tab === $key, 'border border-stone-300 bg-white text-stone-700 hover:bg-stone-100' => $tab !== $key])>{{ $label }}</a>
        @endforeach
    </nav>

    <div class="mt-4 space-y-3">
        @forelse ($bookings as $booking)
            @php($serviceRequest = $booking->serviceRequest)
            <article class="card p-5">
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div class="min-w-0">
                        <h2 class="font-semibold text-stone-900">
                            <a href="{{ route('provider.bookings.show', $booking) }}" class="hover:text-teal-700">{{ $serviceRequest->service->name }} for {{ $serviceRequest->customer->name }}</a>
                        </h2>
                        <p class="text-sm text-stone-600">{{ $booking->timeLabel() }} · {{ $serviceRequest->area_name }} · {{ $booking->priceLabel() }}</p>
                    </div>
                    <div class="flex items-center gap-2">
                        @if ($booking->is_late_cancellation)
                            <span class="rounded-full bg-amber-100 px-2.5 py-0.5 text-xs font-medium text-amber-800">Late cancellation</span>
                        @endif
                        <x-status-badge :status="$booking->status" />
                    </div>
                </div>

                <p class="mt-3 whitespace-pre-line text-sm text-stone-700">{{ $serviceRequest->description }}</p>

                {{-- F12: chat with the customer about this job. --}}
                @include('conversations.partials.start', ['label' => 'Message '.$serviceRequest->customer->name, 'class' => 'mt-3'])

                {{-- F15: the job's next step (On the way → Arrived → In progress) is on its own page. --}}
                @if ($booking->nextJobStatus() && $booking->nextJobStatus() !== \App\Enums\BookingStatus::Completed)
                    <a href="{{ route('provider.bookings.show', $booking) }}" class="btn-primary mt-4">
                        {{ $booking->nextJobStatus() === \App\Enums\BookingStatus::InProgress ? 'Start the job' : 'Update status: '.$booking->nextJobStatus()->label() }}
                    </a>
                @endif

                {{-- F8: mark the job done so the customer can pay; confirm cash; see payment. --}}
                @can('complete', $booking)
                    <form method="POST" action="{{ route('provider.bookings.complete', $booking) }}" class="mt-4">
                        @csrf
                        <button type="submit" class="btn-primary">Mark job done</button>
                    </form>
                @endcan
                @if ($booking->status === \App\Enums\BookingStatus::Completed)
                    @php($payment = $booking->currentPayment())
                    <div class="mt-4 flex flex-wrap items-center gap-3 text-sm">
                        @if ($payment === null)
                            <span class="text-stone-600">Waiting for the customer to pay {{ $booking->payableLabel() }}.</span>
                        @elseif ($payment->status === \App\Enums\PaymentStatus::Pending)
                            @can('confirmCash', $payment)
                                <form method="POST" action="{{ route('provider.payments.confirm-cash', $payment) }}">
                                    @csrf
                                    <button type="submit" class="btn-primary">Confirm {{ $payment->amountLabel() }} cash received</button>
                                </form>
                            @else
                                <span class="text-stone-600">The customer is paying online.</span>
                            @endcan
                        @else
                            <x-status-badge :status="$payment->status" />
                            <span class="text-stone-600">{{ $payment->amountLabel() }} · your share {{ \App\Support\Money::bdt($payment->providerShare()) }}</span>
                            <a href="{{ route('payments.show', $payment) }}" class="link">Details</a>
                        @endif
                    </div>
                @endif

                @if ($booking->status === \App\Enums\BookingStatus::Cancelled)
                    <p class="mt-3 text-xs text-stone-500">
                        Cancelled by the {{ $booking->cancelledByLabel() }}{{ $booking->cancelled_by === \App\Enums\UserRole::Provider ? ' (you)' : '' }}
                        on {{ $booking->cancelled_at->format('j M Y, g:i a') }}{{ $booking->cancel_reason ? ': "'.$booking->cancel_reason.'"' : '.' }}
                    </p>
                @endif

                @if ($booking->canBeCancelled())
                    <details class="mt-4" @if ($errors->any() && old('booking_id') == $booking->id) open @endif>
                        <summary class="cursor-pointer text-sm font-medium text-rose-700">Cancel this booking</summary>
                        <form method="POST" action="{{ route('provider.bookings.cancel', $booking) }}" class="mt-3 space-y-3"
                              onsubmit="return confirm('Cancel this booking? This lowers your reliability score.')">
                            @csrf
                            <input type="hidden" name="booking_id" value="{{ $booking->id }}">
                            <p class="text-sm text-stone-600">The customer's slot is released, and the cancellation lowers your reliability score.</p>
                            <div>
                                <label for="cancel_reason_{{ $booking->id }}" class="label">Reason for the customer</label>
                                <textarea id="cancel_reason_{{ $booking->id }}" name="cancel_reason" rows="2" maxlength="500" class="input" required>{{ old('booking_id') == $booking->id ? old('cancel_reason') : '' }}</textarea>
                                @if (old('booking_id') == $booking->id)
                                    @error('cancel_reason')
                                        <p class="field-error">{{ $message }}</p>
                                    @enderror
                                @endif
                            </div>
                            <button type="submit" class="btn-danger">Cancel booking</button>
                        </form>
                    </details>
                @endif
            </article>
        @empty
            <div class="card text-center text-sm text-stone-600">
                {{ $tab === 'past' ? 'No past bookings yet.' : 'No upcoming bookings yet. Customers can book you once your profile, service area and working hours are set.' }}
            </div>
        @endforelse
    </div>

    <div class="mt-6">{{ $bookings->links() }}</div>
@endsection
