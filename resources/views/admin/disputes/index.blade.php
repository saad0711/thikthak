@extends('layouts.app')

@section('title', 'Dispute Queue — Admin')

{{-- F19, admin side: queue of open, under-review, resolved and rejected disputes. --}}
@section('content')
    <h1 class="page-title">Dispute &amp; Complaint Resolution</h1>
    <p class="mt-1 text-sm text-stone-600">Review customer and provider disputes, inspect private evidence, and issue refunds, warnings, or suspensions.</p>

    <div class="mt-6 grid grid-cols-2 gap-4 sm:grid-cols-4">
        @foreach (\App\Enums\DisputeStatus::cases() as $status)
            <a href="{{ route('admin.disputes.index', ['status' => $status->value]) }}"
               class="card p-4 transition hover:border-teal-300 {{ $currentStatus === $status ? 'border-teal-500 ring-1 ring-teal-500' : '' }}">
                <x-status-badge :status="$status" />
                <p class="mt-2 text-2xl font-semibold tabular-nums">{{ $counts[$status->value] }}</p>
            </a>
        @endforeach
    </div>

    <div class="mt-5 flex flex-wrap gap-2 text-sm">
        <a href="{{ route('admin.disputes.index') }}"
           class="rounded-full px-3.5 py-1.5 font-medium transition {{ $currentStatus === null ? 'bg-teal-700 text-white' : 'border border-stone-200 bg-white text-stone-700 hover:bg-stone-100' }}">
            All
        </a>
        @foreach (\App\Enums\DisputeStatus::cases() as $status)
            <a href="{{ route('admin.disputes.index', ['status' => $status->value]) }}"
               class="rounded-full px-3.5 py-1.5 font-medium transition {{ $currentStatus === $status ? 'bg-teal-700 text-white' : 'border border-stone-200 bg-white text-stone-700 hover:bg-stone-100' }}">
                {{ $status->label() }}
            </a>
        @endforeach
    </div>

    <div class="card mt-6 overflow-x-auto p-0">
        <table class="w-full min-w-[780px] text-sm">
            <thead class="bg-stone-50 text-left text-xs uppercase tracking-wide text-stone-500">
                <tr>
                    <th class="px-4 py-3 font-medium">Ticket</th>
                    <th class="px-4 py-3 font-medium">Booking / Service</th>
                    <th class="px-4 py-3 font-medium">Parties</th>
                    <th class="px-4 py-3 font-medium">Opened</th>
                    <th class="px-4 py-3 font-medium">Status</th>
                    <th class="px-4 py-3 text-right font-medium">Action</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-stone-100">
                @forelse ($disputes as $dispute)
                    <tr>
                        <td class="px-4 py-3 font-semibold text-stone-900">#{{ $dispute->id }}</td>
                        <td class="px-4 py-3">
                            <p class="font-medium text-stone-900">{{ $dispute->booking->serviceRequest->service->name }}</p>
                            <p class="line-clamp-1 text-xs text-stone-500">{{ $dispute->reason }}</p>
                        </td>
                        <td class="px-4 py-3 text-xs text-stone-600">
                            <p>Customer: <strong class="text-stone-800">{{ $dispute->booking->customer->name }}</strong></p>
                            <p>Provider: <strong class="text-stone-800">{{ $dispute->booking->providerProfile->user->name }}</strong></p>
                            <p class="text-stone-500">Raised by {{ $dispute->raiser->name }}</p>
                        </td>
                        <td class="whitespace-nowrap px-4 py-3 text-xs text-stone-600">{{ $dispute->opened_at->format('j M Y, g:i a') }}</td>
                        <td class="px-4 py-3">
                            <x-status-badge :status="$dispute->status" />
                            @if ($dispute->isActive())
                                <span class="mt-1 block text-[11px] font-medium text-rose-700">Payout frozen</span>
                            @endif
                        </td>
                        <td class="px-4 py-3 text-right">
                            <a href="{{ route('admin.disputes.show', $dispute) }}" class="btn-secondary text-xs">
                                {{ $dispute->isActive() ? 'Review' : 'View' }}
                            </a>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="6" class="px-4 py-8 text-center text-stone-600">No disputes match this filter.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div class="mt-6">{{ $disputes->links() }}</div>
@endsection
