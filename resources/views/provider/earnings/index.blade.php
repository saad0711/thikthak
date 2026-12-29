@extends('layouts.app')

@section('title', 'Earnings and payouts')

{{-- F16: balances, the monthly chart, payout requests and the earnings history. --}}
@section('content')
    @php($money = fn ($amount) => \App\Support\Money::bdt($amount))

    <div class="flex flex-wrap items-end justify-between gap-4">
        <div>
            <h1 class="page-title">Earnings and payouts</h1>
            <p class="mt-1 text-sm text-stone-600">Your share of each job after the {{ config('thikthak.payments.commission_percent') }}% platform commission.</p>
        </div>
        <a href="{{ route('provider.payments.index') }}" class="btn-secondary">Payments and cash to confirm</a>
    </div>

    <div class="mt-6 grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
        <div class="card p-4">
            <p class="text-sm text-stone-500">Available to withdraw</p>
            <p @class(['mt-1 text-2xl font-semibold tabular-nums', 'text-teal-700' => $balances['available'] >= 0, 'text-rose-700' => $balances['available'] < 0])>{{ $money($balances['available']) }}</p>
            @if ($balances['available'] < 0)
                <p class="mt-1 text-xs text-stone-500">You owe this to ThikThak. It comes off your next online payments.</p>
            @endif
        </div>
        <div class="card p-4">
            <p class="text-sm text-stone-500">On hold</p>
            <p class="mt-1 text-2xl font-semibold tabular-nums">{{ $money($balances['pending']) }}</p>
            <p class="mt-1 text-xs text-stone-500">Available {{ config('thikthak.payouts.hold_days') }} days after the customer pays</p>
        </div>
        <div class="card p-4">
            <p class="text-sm text-stone-500">Frozen</p>
            <p class="mt-1 text-2xl font-semibold tabular-nums">{{ $money($balances['frozen']) }}</p>
            <p class="mt-1 text-xs text-stone-500">Until an admin decides the dispute</p>
        </div>
        <div class="card p-4">
            <p class="text-sm text-stone-500">Paid out or requested</p>
            <p class="mt-1 text-2xl font-semibold tabular-nums">{{ $money($balances['withdrawn']) }}</p>
        </div>
    </div>

    <div class="mt-6 grid gap-6 lg:grid-cols-3">
        <section class="card lg:col-span-2">
            <h2 class="font-semibold">Earned per month</h2>
            <div class="mt-4">
                <x-bar-chart :points="$monthly" :format="$money" aria-label="Earned per month" />
            </div>
        </section>

        <section class="card">
            <h2 class="font-semibold">Request a payout</h2>
            <p class="mt-1 text-sm text-stone-600">At least {{ $money(config('thikthak.payouts.minimum')) }}, sent to your bKash number after an admin approves it.</p>
            @if ($balances['available'] >= config('thikthak.payouts.minimum'))
                <form method="POST" action="{{ route('provider.payout-requests.store') }}" class="mt-4 space-y-4">
                    @csrf
                    <x-input label="Amount (BDT)" name="amount" type="number" step="0.01" :min="config('thikthak.payouts.minimum')" :max="$balances['available']" required />
                    <x-input label="bKash number" name="bkash_number" inputmode="numeric" maxlength="11" placeholder="01XXXXXXXXX" required />
                    <button type="submit" class="btn-primary">Request payout</button>
                </form>
            @else
                <p class="mt-4 rounded-lg bg-stone-100 px-3 py-2 text-sm text-stone-600">You can request one once {{ $money(config('thikthak.payouts.minimum')) }} is available.</p>
            @endif
        </section>
    </div>

    <section class="card mt-6 overflow-x-auto p-0">
        <h2 class="px-4 pt-4 font-semibold">Payout requests</h2>
        <table class="mt-3 w-full min-w-[560px] text-sm">
            <thead class="bg-stone-50 text-left text-xs uppercase tracking-wide text-stone-500">
                <tr>
                    <th class="px-4 py-3 font-medium">Requested</th>
                    <th class="px-4 py-3 font-medium">bKash</th>
                    <th class="px-4 py-3 text-right font-medium">Amount</th>
                    <th class="px-4 py-3 font-medium">Status</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-stone-100">
                @forelse ($payouts as $payout)
                    <tr>
                        <td class="whitespace-nowrap px-4 py-3 text-stone-600">{{ $payout->requested_at?->format('j M Y') }}</td>
                        <td class="px-4 py-3 tabular-nums">{{ $payout->bkash_number }}</td>
                        <td class="px-4 py-3 text-right font-medium tabular-nums">{{ $payout->amountLabel() }}</td>
                        <td class="px-4 py-3">
                            <x-status-badge :status="$payout->status" />
                            @if ($payout->rejection_reason)
                                <span class="mt-1 block text-xs text-stone-600">{{ $payout->rejection_reason }}</span>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="4" class="px-4 py-6 text-center text-stone-600">No payout requests yet.</td></tr>
                @endforelse
            </tbody>
        </table>
        <div class="px-4 pb-4">{{ $payouts->links() }}</div>
    </section>

    <section class="card mt-6 overflow-x-auto p-0">
        <h2 class="px-4 pt-4 font-semibold">Earnings history</h2>
        <table class="mt-3 w-full min-w-[720px] text-sm">
            <thead class="bg-stone-50 text-left text-xs uppercase tracking-wide text-stone-500">
                <tr>
                    <th class="px-4 py-3 font-medium">Paid on</th>
                    <th class="px-4 py-3 font-medium">Job</th>
                    <th class="px-4 py-3 text-right font-medium">Customer paid</th>
                    <th class="px-4 py-3 text-right font-medium">Commission</th>
                    <th class="px-4 py-3 text-right font-medium">You earned</th>
                    <th class="px-4 py-3 font-medium">Status</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-stone-100">
                @forelse ($history as $payment)
                    @php($state = $payment->earningState())
                    <tr>
                        <td class="whitespace-nowrap px-4 py-3 text-stone-600">{{ $payment->settled_at->format('j M Y') }}</td>
                        <td class="px-4 py-3"><a href="{{ route('payments.show', $payment) }}" class="font-medium hover:underline">{{ $payment->booking->serviceRequest->service->name }}</a></td>
                        <td class="px-4 py-3 text-right tabular-nums">
                            {{ $payment->amountLabel() }}
                            @if ($payment->isPartlyRefunded())
                                <span class="block text-xs text-violet-700">{{ $money($payment->refundedAmount()) }} refunded</span>
                            @endif
                        </td>
                        <td class="px-4 py-3 text-right tabular-nums text-stone-600">{{ $money($payment->netCommission()) }}</td>
                        <td class="px-4 py-3 text-right font-medium tabular-nums">{{ $money($payment->providerShare()) }}</td>
                        <td class="px-4 py-3">
                            <x-status-badge :status="$state" />
                            @if ($state === \App\Enums\EarningState::Pending)
                                <span class="mt-1 block text-xs text-stone-500">until {{ $payment->availableFrom()->format('j M') }}</span>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="px-4 py-6 text-center text-stone-600">No earnings yet. Customers pay after you mark a job done.</td></tr>
                @endforelse
            </tbody>
        </table>
        <div class="px-4 pb-4">{{ $history->links() }}</div>
    </section>
@endsection
