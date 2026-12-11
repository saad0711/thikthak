@extends('layouts.app')

@section('title', 'Promo codes')

{{-- F9: the admin's list of promo codes, with usage and an on/off switch. --}}
@section('content')
    <div class="flex flex-wrap items-center justify-between gap-4">
        <div>
            <h1 class="page-title">Promo codes</h1>
            <p class="mt-1 text-sm text-stone-600">Customers apply these at checkout, before they pay.</p>
        </div>
        <a class="btn-primary" href="{{ route('admin.promos.create') }}">Create a promo code</a>
    </div>

    <div class="mt-6 overflow-x-auto rounded-xl border bg-white">
        <table class="min-w-full text-sm">
            <thead>
                <tr class="border-b bg-stone-50 text-left text-stone-500">
                    <th class="p-3 font-medium">Code</th>
                    <th class="p-3 font-medium">Discount</th>
                    <th class="p-3 font-medium">Rules</th>
                    <th class="p-3 font-medium">Valid</th>
                    <th class="p-3 font-medium">Used</th>
                    <th class="p-3 font-medium">Status</th>
                    <th class="p-3"></th>
                </tr>
            </thead>
            <tbody>
                @forelse ($promos as $promo)
                    <tr class="border-b last:border-b-0">
                        <td class="p-3 font-mono font-semibold">{{ $promo->code }}</td>
                        <td class="p-3">
                            {{ $promo->discountLabel() }}
                            @if ($promo->max_discount !== null)
                                <span class="text-stone-500">(up to {{ \App\Support\Money::bdt($promo->max_discount) }})</span>
                            @endif
                        </td>
                        <td class="p-3 text-stone-600">
                            Min. {{ \App\Support\Money::bdt($promo->min_order_amount) }}
                            @if ($promo->category)
                                · {{ $promo->category->name }} only
                            @endif
                            @if ($promo->per_user_usage_limit !== null)
                                · {{ $promo->per_user_usage_limit }} per customer
                            @endif
                        </td>
                        <td class="p-3 text-stone-600">{{ $promo->starts_at->format('j M') }} – {{ $promo->expires_at->format('j M Y') }}</td>
                        <td class="p-3">{{ $promo->redemptions_count }}{{ $promo->total_usage_limit !== null ? ' / '.$promo->total_usage_limit : '' }}</td>
                        <td class="p-3">
                            @if (! $promo->is_active)
                                <span class="rounded-full bg-stone-200 px-2.5 py-0.5 text-xs font-medium text-stone-700">Off</span>
                            @elseif ($promo->isCurrentlyValid())
                                <span class="rounded-full bg-emerald-100 px-2.5 py-0.5 text-xs font-medium text-emerald-800">Live</span>
                            @else
                                <span class="rounded-full bg-amber-100 px-2.5 py-0.5 text-xs font-medium text-amber-800">{{ now()->lt($promo->starts_at) ? 'Scheduled' : 'Expired' }}</span>
                            @endif
                        </td>
                        <td class="p-3">
                            <div class="flex items-center justify-end gap-3">
                                <a class="link" href="{{ route('admin.promos.edit', $promo) }}">Edit</a>
                                <form method="POST" action="{{ route('admin.promos.toggle', $promo) }}">
                                    @csrf
                                    @method('PATCH')
                                    <button type="submit" class="link">{{ $promo->is_active ? 'Switch off' : 'Switch on' }}</button>
                                </form>
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td class="p-6 text-center text-stone-500" colspan="7">No promo codes yet.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div class="mt-6">{{ $promos->links() }}</div>
@endsection
