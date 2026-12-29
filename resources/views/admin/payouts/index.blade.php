@extends('layouts.app')

@section('title', 'Payout requests')

{{-- F16, admin side: approve or reject a request, send the money in bKash, then mark it paid. --}}
@section('content')
    <h1 class="page-title">Payout requests</h1>
    <p class="mt-1 text-sm text-stone-600">Approve a request, send the money in bKash, then mark it as paid.</p>

    <nav class="mt-4 flex flex-wrap gap-2 text-sm" aria-label="Filter by status">
        @foreach ([null, ...$statuses] as $status)
            <a href="{{ route('admin.payout-requests.index', array_filter(['status' => $status?->value])) }}"
               @class(['rounded-full px-3 py-1', 'bg-teal-700 text-white' => $status === $currentStatus, 'border border-stone-300 bg-white text-stone-700 hover:bg-stone-100' => $status !== $currentStatus])>{{ $status?->label() ?? 'All' }}</a>
        @endforeach
    </nav>

    @error('reason') <p class="field-error mt-4">{{ $message }}</p> @enderror

    <ul class="mt-6 space-y-3">
        @forelse ($payoutRequests as $payout)
            <li class="card p-4 text-sm">
                <div class="flex flex-wrap items-start justify-between gap-4">
                    <div>
                        <p class="font-semibold"><a href="{{ route('admin.users.show', $payout->providerProfile->user) }}" class="hover:underline">{{ $payout->providerProfile->user->name }}</a> · {{ $payout->amountLabel() }}</p>
                        <p class="mt-1 text-stone-600">bKash {{ $payout->bkash_number }} · requested {{ $payout->requested_at?->format('j M Y, g:i a') }}</p>
                        @if ($payout->rejection_reason)
                            <p class="mt-1 text-stone-600">Rejected: {{ $payout->rejection_reason }}</p>
                        @endif
                    </div>
                    <x-status-badge :status="$payout->status" />
                </div>

                @if (in_array($payout->status, [\App\Enums\PayoutStatus::Pending, \App\Enums\PayoutStatus::Approved], true))
                    <div class="mt-4 flex flex-wrap items-start gap-3">
                        @if ($payout->status === \App\Enums\PayoutStatus::Pending)
                            <form method="POST" action="{{ route('admin.payout-requests.approve', $payout) }}">
                                @csrf
                                <button type="submit" class="btn-primary">Approve</button>
                            </form>
                        @else
                            <form method="POST" action="{{ route('admin.payout-requests.mark-paid', $payout) }}">
                                @csrf
                                <button type="submit" class="btn-primary">Mark as paid</button>
                            </form>
                        @endif
                        <details>
                            <summary class="btn-secondary list-none">Reject</summary>
                            <form method="POST" action="{{ route('admin.payout-requests.reject', $payout) }}" class="mt-3 flex flex-wrap items-start gap-3">
                                @csrf
                                <label for="reason_{{ $payout->id }}" class="sr-only">Reason</label>
                                <input id="reason_{{ $payout->id }}" name="reason" class="input max-w-xs" placeholder="Reason, shown to the provider" minlength="5" maxlength="500" required>
                                <button type="submit" class="btn-danger">Reject payout</button>
                            </form>
                        </details>
                    </div>
                @endif
            </li>
        @empty
            <li class="card text-sm text-stone-600">No payout requests here.</li>
        @endforelse
    </ul>

    <div class="mt-6">{{ $payoutRequests->links() }}</div>
@endsection
