@extends('layouts.app')

@section('content')
<div class="mx-auto max-w-6xl px-4 py-8">
    <h1 class="text-2xl font-semibold">Provider payout requests</h1>
    @if (session('status'))
        <p class="my-4 rounded bg-green-50 p-3 text-green-800">{{ session('status') }}</p>
    @endif
    <div class="mt-6 overflow-x-auto rounded-lg border bg-white">
        <table class="w-full text-left text-sm">
            <thead class="bg-gray-50"><tr><th class="p-3">Provider</th><th class="p-3">Amount</th><th class="p-3">bKash</th><th class="p-3">Requested</th><th class="p-3">Status</th><th class="p-3">Actions</th></tr></thead>
            <tbody>
            @forelse ($payoutRequests as $payout)
                <tr class="border-t">
                    <td class="p-3">{{ $payout->providerProfile?->user?->name ?? 'Provider' }}</td>
                    <td class="p-3">৳{{ number_format((float) $payout->amount, 2) }}</td>
                    <td class="p-3">{{ $payout->bkash_number }}</td>
                    <td class="p-3">{{ $payout->requested_at?->format('d M Y, h:i A') }}</td>
                    <td class="p-3">{{ ucfirst($payout->status) }}</td>
                    <td class="p-3">
                        @if ($payout->status === 'pending')
                            <form method="POST" action="{{ route('admin.payout-requests.approve', $payout) }}" class="mb-2">@csrf<button class="text-green-700 underline">Approve</button></form>
                            <form method="POST" action="{{ route('admin.payout-requests.reject', $payout) }}" class="flex gap-2">@csrf<input name="reason" required minlength="5" maxlength="500" placeholder="Reason" class="w-32 rounded border px-2 py-1"><button class="text-red-700 underline">Reject</button></form>
                        @elseif ($payout->status === 'approved')
                            <form method="POST" action="{{ route('admin.payout-requests.mark-paid', $payout) }}">@csrf<button class="text-blue-700 underline">Mark as paid</button></form>
                        @else
                            <span class="text-gray-500">No action</span>
                        @endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="6" class="p-4 text-gray-500">No payout requests found.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    <div class="mt-4">{{ $payoutRequests->links() }}</div>
</div>
@endsection
