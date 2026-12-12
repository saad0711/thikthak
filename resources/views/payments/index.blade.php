@extends('layouts.app')

@section('title', 'Payments')

{{-- F8: the customer's payment history. --}}
@section('content')
    <h1 class="page-title">Payments</h1>
    <p class="mt-1 text-sm text-stone-600">Everything you've paid on ThikThak, with a PDF receipt for each payment.</p>

    <div class="card mt-6 overflow-x-auto p-0">
        <table class="w-full min-w-[640px] text-sm">
            <thead class="bg-stone-50 text-left text-xs uppercase tracking-wide text-stone-500">
                <tr>
                    <th class="px-4 py-3 font-medium">Date</th>
                    <th class="px-4 py-3 font-medium">Job</th>
                    <th class="px-4 py-3 font-medium">Method</th>
                    <th class="px-4 py-3 text-right font-medium">Amount</th>
                    <th class="px-4 py-3 font-medium">Status</th>
                    <th class="px-4 py-3"></th>
                </tr>
            </thead>
            <tbody class="divide-y divide-stone-100">
                @forelse ($payments as $payment)
                    <tr>
                        <td class="whitespace-nowrap px-4 py-3 text-stone-600">{{ ($payment->settled_at ?? $payment->created_at)->format('j M Y') }}</td>
                        <td class="px-4 py-3">
                            <span class="font-medium">{{ $payment->booking->serviceRequest->service->name }}</span>
                            <span class="block text-xs text-stone-500">{{ $payment->providerProfile->user->name }}</span>
                        </td>
                        <td class="px-4 py-3 text-stone-600">{{ $payment->method->label() }}</td>
                        <td class="px-4 py-3 text-right font-medium tabular-nums">{{ $payment->amountLabel() }}</td>
                        <td class="px-4 py-3"><x-status-badge :status="$payment->status" /></td>
                        <td class="whitespace-nowrap px-4 py-3 text-right">
                            @if ($payment->hasReceipt())
                                <a href="{{ route('payments.receipt', $payment) }}" class="link">Receipt (PDF)</a>
                            @else
                                <a href="{{ route('payments.show', $payment) }}" class="link">Details</a>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="px-4 py-8 text-center text-stone-600">No payments yet. You pay for a job once the provider marks it done.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div class="mt-6">{{ $payments->links() }}</div>
@endsection
