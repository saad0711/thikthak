@extends('layouts.app')

@section('content')
<div class="mx-auto max-w-5xl px-4 py-8">
    <h1 class="text-2xl font-semibold">Earnings & Payouts</h1>
    <p class="mt-1 text-sm text-gray-600">Your earnings are calculated using the provider payable amount after commission.</p>

    @if (session('status'))
        <p class="my-4 rounded bg-green-50 p-3 text-green-800">{{ session('status') }}</p>
    @endif

    <div class="mt-6 grid gap-4 sm:grid-cols-2">
        <div class="rounded-lg border bg-white p-5">
            <p class="text-sm text-gray-600">Pending earnings</p>
            <p class="mt-2 text-2xl font-semibold">৳{{ number_format((float) $profile->pending_balance, 2) }}</p>
        </div>
        <div class="rounded-lg border bg-white p-5">
            <p class="text-sm text-gray-600">Available balance</p>
            <p class="mt-2 text-2xl font-semibold">৳{{ number_format((float) $profile->available_balance, 2) }}</p>
        </div>
    </div>

    <div class="mt-6 rounded-lg border bg-white p-5">
        <h2 class="text-lg font-semibold">Balance overview</h2>
        <div class="mx-auto mt-4 max-w-sm">
            <canvas id="f16-balance-chart"
                    data-pending="{{ (float) $chart['pending'] }}"
                    data-available="{{ (float) $chart['available'] }}"
                    aria-label="Pending and available earnings chart"></canvas>
        </div>
    </div>

    <div class="mt-6 rounded-lg border bg-white p-5">
        <h2 class="text-lg font-semibold">Request a payout</h2>
        <p class="mt-1 text-sm text-gray-600">The requested amount is reserved until the administrator approves or rejects it.</p>
        <form method="POST" action="{{ route('provider.payout-requests.store') }}" class="mt-4 grid gap-4 sm:grid-cols-2">
            @csrf
            <label class="block text-sm">Amount (BDT)
                <input name="amount" type="number" min="0.01" step="0.01" required
                       class="mt-1 w-full rounded border px-3 py-2" value="{{ old('amount') }}">
                @error('amount') <span class="text-red-600">{{ $message }}</span> @enderror
            </label>
            <label class="block text-sm">bKash number
                <input name="bkash_number" type="text" inputmode="numeric" maxlength="11" required
                       class="mt-1 w-full rounded border px-3 py-2" value="{{ old('bkash_number') }}" placeholder="01XXXXXXXXX">
                @error('bkash_number') <span class="text-red-600">{{ $message }}</span> @enderror
            </label>
            <div class="sm:col-span-2">
                <button class="rounded bg-blue-700 px-4 py-2 text-white">Submit payout request</button>
            </div>
        </form>
    </div>

    <div class="mt-6 rounded-lg border bg-white p-5">
        <h2 class="text-lg font-semibold">Payout history</h2>
        <div class="mt-3 overflow-x-auto">
            <table class="w-full text-left text-sm">
                <thead><tr class="border-b"><th class="p-2">Requested</th><th class="p-2">Amount</th><th class="p-2">bKash</th><th class="p-2">Status</th><th class="p-2">Note</th></tr></thead>
                <tbody>
                @forelse ($payoutRequests as $payout)
                    <tr class="border-b"><td class="p-2">{{ $payout->requested_at?->format('d M Y') }}</td><td class="p-2">৳{{ number_format((float) $payout->amount, 2) }}</td><td class="p-2">{{ $payout->bkash_number }}</td><td class="p-2">{{ ucfirst($payout->status) }}</td><td class="p-2">{{ $payout->rejection_reason ?: '-' }}</td></tr>
                @empty
                    <tr><td colspan="5" class="p-3 text-gray-500">No payout requests yet.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        <div class="mt-4">{{ $payoutRequests->links() }}</div>
    </div>
</div>
@endsection
