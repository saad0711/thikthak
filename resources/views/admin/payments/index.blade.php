@extends('layouts.app')

@section('title', 'Payments')

{{-- F8, admin side: every payment, the platform's commission, and refunds. --}}
@section('content')
    <h1 class="page-title">Payments</h1>

    <div class="mt-6 grid gap-4 sm:grid-cols-3">
        <div class="card p-4">
            <p class="text-sm text-stone-500">Paid volume</p>
            <p class="mt-1 text-2xl font-semibold tabular-nums">{{ \App\Support\Money::bdt($totals['volume']) }}</p>
        </div>
        <div class="card p-4">
            <p class="text-sm text-stone-500">Commission earned</p>
            <p class="mt-1 text-2xl font-semibold tabular-nums text-teal-700">{{ \App\Support\Money::bdt($totals['commission']) }}</p>
        </div>
        <div class="card p-4">
            <p class="text-sm text-stone-500">Refunded</p>
            <p class="mt-1 text-2xl font-semibold tabular-nums">{{ \App\Support\Money::bdt($totals['refunded']) }}</p>
        </div>
    </div>

    <div class="mt-6 space-y-3">
        @forelse ($payments as $payment)
            <article class="card p-4">
                <div class="flex flex-wrap items-start justify-between gap-3 text-sm">
                    <div class="min-w-0">
                        <a href="{{ route('payments.show', $payment) }}" class="font-medium hover:underline">{{ $payment->booking->serviceRequest->service->name }} · {{ $payment->amountLabel() }}</a>
                        <p class="text-xs text-stone-500">
                            {{ $payment->customer->name }} → {{ $payment->providerProfile->user->name }} ·
                            {{ $payment->methodLabel() }} · commission {{ \App\Support\Money::bdt($payment->commission) }} ·
                            {{ ($payment->settled_at ?? $payment->created_at)->format('j M Y, g:i a') }} · {{ $payment->transaction_reference }}
                        </p>
                    </div>
                    <x-status-badge :status="$payment->status" />
                </div>

                @can('refund', $payment)
                    <details class="mt-3" @if ($errors->any() && old('payment_id') == $payment->id) open @endif>
                        <summary class="cursor-pointer text-sm font-medium text-violet-700">Refund this payment</summary>
                        <form method="POST" action="{{ route('admin.payments.refund', $payment) }}" class="mt-3 flex flex-wrap items-start gap-3">
                            @csrf
                            <input type="hidden" name="payment_id" value="{{ $payment->id }}">
                            <div class="min-w-0 flex-1">
                                <label for="reason_{{ $payment->id }}" class="sr-only">Reason</label>
                                <input id="reason_{{ $payment->id }}" name="reason" class="input" placeholder="Reason for the refund" maxlength="500" required
                                       value="{{ old('payment_id') == $payment->id ? old('reason') : '' }}">
                                @if (old('payment_id') == $payment->id)
                                    @error('reason') <p class="field-error">{{ $message }}</p> @enderror
                                @endif
                            </div>
                            <button type="submit" class="btn-secondary">Refund {{ \App\Support\Money::bdt($payment->refundableAmount()) }}</button>
                        </form>
                    </details>
                @endcan
            </article>
        @empty
            <div class="card text-center text-sm text-stone-600">No payments yet.</div>
        @endforelse
    </div>

    <div class="mt-6">{{ $payments->links() }}</div>
@endsection
