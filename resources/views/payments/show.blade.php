@extends('layouts.app')

@section('title', 'Payment '.$payment->transaction_reference)

{{-- F8: one payment. Once paid, this is the on-screen receipt with the PDF to download. --}}
@section('content')
    @php
        $booking = $payment->booking;
        $status = $payment->status;
        $isCustomer = auth()->id() === $payment->customer_id;
    @endphp

    <div class="mx-auto max-w-2xl space-y-6">
        @if ($status === \App\Enums\PaymentStatus::Paid)
            <div class="card border-emerald-200 bg-emerald-50/60 text-center">
                <div class="mx-auto flex size-12 items-center justify-center rounded-full bg-emerald-600 text-2xl text-white" aria-hidden="true">✓</div>
                <h1 class="mt-3 text-xl font-semibold text-emerald-900">Payment received</h1>
                <p class="mt-1 text-3xl font-semibold tabular-nums text-stone-900">{{ $payment->amountLabel() }}</p>
                <p class="mt-1 text-sm text-stone-600">Receipt {{ $payment->receipt_number }} · {{ $payment->settled_at->format('j F Y, g:i a') }}</p>
                @if ($payment->isPartlyRefunded())
                    <p class="mt-1 text-sm font-medium text-violet-800">{{ \App\Support\Money::bdt($payment->refundedAmount()) }} was refunded: "{{ $payment->refunds->last()->reason }}"</p>
                @endif
                <a href="{{ route('payments.receipt', $payment) }}" class="btn-primary mt-4">Download PDF receipt</a>
            </div>
        @elseif ($status === \App\Enums\PaymentStatus::Refunded)
            <div class="card border-violet-200 bg-violet-50/60 text-center">
                <h1 class="text-xl font-semibold text-violet-900">Refunded</h1>
                <p class="mt-1 text-3xl font-semibold tabular-nums text-stone-900">{{ $payment->amountLabel() }}</p>
                @if ($refund = $payment->refunds->last())
                    <p class="mt-1 text-sm text-stone-600">{{ $refund->processed_at->format('j F Y') }} · "{{ $refund->reason }}"</p>
                @endif
                <a href="{{ route('payments.receipt', $payment) }}" class="btn-secondary mt-4">Download PDF receipt</a>
            </div>
        @elseif ($status === \App\Enums\PaymentStatus::Pending)
            <div class="card text-center">
                <h1 class="text-xl font-semibold">Waiting for the payment</h1>
                <p class="mt-1 text-sm text-stone-600">
                    @if ($payment->method === \App\Enums\PaymentMethod::Cash)
                        {{ $payment->providerProfile->user->name }} confirms the {{ $payment->amountLabel() }} cash payment once they receive it.
                    @else
                        The gateway hasn't confirmed this payment yet.
                    @endif
                </p>
            </div>
        @else
            <div class="card border-rose-200 bg-rose-50/60 text-center">
                <h1 class="text-xl font-semibold text-rose-900">{{ $status === \App\Enums\PaymentStatus::Failed ? 'The payment didn\'t go through' : 'Payment cancelled' }}</h1>
                <p class="mt-1 text-sm text-stone-600">No money was taken. You can try again or pay in cash.</p>
                @if ($isCustomer && $booking->canBePaid())
                    <div class="mt-4 flex flex-wrap justify-center gap-3">
                        <form method="POST" action="{{ route('payments.store', $booking) }}">
                            @csrf
                            <input type="hidden" name="method" value="online">
                            <button type="submit" class="btn-primary">Try again</button>
                        </form>
                        <form method="POST" action="{{ route('payments.store', $booking) }}">
                            @csrf
                            <input type="hidden" name="method" value="cash">
                            <button type="submit" class="btn-secondary">Pay in cash</button>
                        </form>
                    </div>
                @endif
            </div>
        @endif

        <section class="card">
            <h2 class="font-semibold">Details</h2>
            <dl class="mt-3 grid grid-cols-1 gap-x-6 gap-y-3 text-sm sm:grid-cols-2">
                <div><dt class="text-stone-500">Job</dt><dd class="font-medium">{{ $booking->serviceRequest->service->name }} (booking #{{ $booking->id }})</dd></div>
                <div><dt class="text-stone-500">Provider</dt><dd class="font-medium">{{ $payment->providerProfile->user->name }}</dd></div>
                <div><dt class="text-stone-500">Method</dt><dd class="font-medium">{{ $payment->methodLabel() }}</dd></div>
                <div><dt class="text-stone-500">Transaction ID</dt><dd class="font-medium tabular-nums">{{ $payment->transaction_reference }}</dd></div>
                @if (! $isCustomer)
                    <div><dt class="text-stone-500">Platform commission ({{ rtrim(rtrim($payment->commission_rate, '0'), '.') }}%)</dt><dd class="font-medium">{{ \App\Support\Money::bdt($payment->netCommission()) }}</dd></div>
                    <div><dt class="text-stone-500">Provider's share</dt><dd class="font-medium">{{ \App\Support\Money::bdt($payment->providerShare()) }}</dd></div>
                @endif
            </dl>
            @if ($isCustomer)
                <a href="{{ route('bookings.show', $booking) }}" class="link mt-4 inline-block text-sm">Back to the booking</a>
            @endif
        </section>
    </div>
@endsection
