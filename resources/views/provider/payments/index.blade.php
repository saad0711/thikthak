@extends('layouts.app')

@section('title', 'Payments for your jobs')

{{-- F8, provider side: payments for your jobs, the platform commission, and cash to confirm. --}}
@section('content')
    <nav class="text-sm text-stone-500"><a href="{{ route('provider.earnings.index') }}" class="hover:text-stone-800">Earnings</a> / <span class="text-stone-800">Payments</span></nav>
    <h1 class="page-title mt-3">Payments for your jobs</h1>
    <p class="mt-1 text-sm text-stone-600">Payments for your jobs. ThikThak keeps a {{ config('thikthak.payments.commission_percent') }}% commission on each payment.</p>

    <div class="mt-6 grid gap-4 sm:grid-cols-3">
        <div class="card p-4">
            <p class="text-sm text-stone-500">Received</p>
            <p class="mt-1 text-2xl font-semibold tabular-nums">{{ \App\Support\Money::bdt($totals['received']) }}</p>
        </div>
        <div class="card p-4">
            <p class="text-sm text-stone-500">Platform commission</p>
            <p class="mt-1 text-2xl font-semibold tabular-nums">{{ \App\Support\Money::bdt($totals['commission']) }}</p>
        </div>
        <div class="card p-4">
            <p class="text-sm text-stone-500">Your share</p>
            <p class="mt-1 text-2xl font-semibold tabular-nums text-teal-700">{{ \App\Support\Money::bdt($totals['received'] - $totals['commission']) }}</p>
        </div>
    </div>

    <div class="card mt-6 overflow-x-auto p-0">
        <table class="w-full min-w-[720px] text-sm">
            <thead class="bg-stone-50 text-left text-xs uppercase tracking-wide text-stone-500">
                <tr>
                    <th class="px-4 py-3 font-medium">Date</th>
                    <th class="px-4 py-3 font-medium">Job</th>
                    <th class="px-4 py-3 font-medium">Method</th>
                    <th class="px-4 py-3 text-right font-medium">Amount</th>
                    <th class="px-4 py-3 text-right font-medium">Commission</th>
                    <th class="px-4 py-3 text-right font-medium">Your share</th>
                    <th class="px-4 py-3 font-medium">Status</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-stone-100">
                @forelse ($payments as $payment)
                    <tr>
                        <td class="whitespace-nowrap px-4 py-3 text-stone-600">{{ ($payment->settled_at ?? $payment->created_at)->format('j M Y') }}</td>
                        <td class="px-4 py-3">
                            <a href="{{ route('payments.show', $payment) }}" class="font-medium hover:underline">{{ $payment->booking->serviceRequest->service->name }}</a>
                            <span class="block text-xs text-stone-500">{{ $payment->customer->name }}</span>
                        </td>
                        <td class="px-4 py-3 text-stone-600">{{ $payment->method->label() }}</td>
                        <td class="px-4 py-3 text-right tabular-nums">{{ $payment->amountLabel() }}</td>
                        <td class="px-4 py-3 text-right tabular-nums text-stone-600">{{ \App\Support\Money::bdt($payment->netCommission()) }}</td>
                        <td class="px-4 py-3 text-right font-medium tabular-nums">{{ \App\Support\Money::bdt($payment->providerShare()) }}</td>
                        <td class="px-4 py-3">
                            @can('confirmCash', $payment)
                                <form method="POST" action="{{ route('provider.payments.confirm-cash', $payment) }}">
                                    @csrf
                                    <button type="submit" class="btn-primary px-3 py-1 text-xs">Confirm cash received</button>
                                </form>
                            @else
                                <x-status-badge :status="$payment->status" />
                                @if ($payment->isPartlyRefunded())
                                    <span class="mt-1 block text-xs text-violet-700">{{ \App\Support\Money::bdt($payment->refundedAmount()) }} refunded</span>
                                @endif
                                @if ($payment->isPayoutFrozen())
                                    <span class="mt-1 inline-block rounded-full bg-rose-100 px-2 py-0.5 text-[11px] font-medium text-rose-800">
                                        Payout frozen (dispute open)
                                    </span>
                                @endif
                            @endcan
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="px-4 py-8 text-center text-stone-600">No payments yet. Customers pay after you mark a job done.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div class="mt-6">{{ $payments->links() }}</div>
@endsection
