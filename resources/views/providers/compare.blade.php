@extends('layouts.app')

@section('title', 'Compare providers')

{{-- F3: 2–4 providers side by side. The best value in each row is highlighted. --}}
@section('content')
    <div class="flex flex-wrap items-end justify-between gap-4">
        <div>
            <h1 class="page-title">Compare providers</h1>
            <p class="mt-1 text-sm text-stone-600">
                @if ($serviceRequest)
                    Quotes for "{{ $serviceRequest->title }}".
                @elseif ($service)
                    Prices for {{ $service->name }}.
                @endif
                <span class="rounded bg-emerald-100 px-1.5 py-0.5 text-emerald-800">Highlighted</span> is the best in each row.
                Every figure comes from real bookings, quotes, reviews and responses.
            </p>
        </div>
        <a href="{{ $serviceRequest ? route('requests.show', $serviceRequest) : url()->previous() }}" class="btn-secondary">Back</a>
    </div>

    @if ($unavailable > 0)
        <p class="mt-4 rounded-lg bg-amber-50 px-4 py-3 text-sm text-amber-900">
            {{ $unavailable }} of the providers you picked {{ $unavailable === 1 ? 'isn\'t' : 'aren\'t' }} available right now, so {{ $unavailable === 1 ? 'it is' : 'they are' }} left out.
        </p>
    @endif

    <div class="mt-6 overflow-x-auto rounded-xl border bg-white">
        <table class="min-w-full text-sm">
            <thead>
                <tr class="border-b bg-stone-50">
                    <th class="w-44 p-3 text-left font-medium text-stone-500">Provider</th>
                    @foreach ($providers as $provider)
                        <th class="p-3 text-left align-top">
                            <a class="link font-semibold" href="{{ route('providers.show', $provider) }}">{{ $provider->user->name }}</a>
                            <div class="mt-1"><x-verified-badge :profile="$provider" /></div>
                        </th>
                    @endforeach
                </tr>
            </thead>
            <tbody>
                @foreach ($rows as $row)
                    <tr class="border-b last:border-b-0">
                        <th class="p-3 text-left font-medium text-stone-500">{{ $row['label'] }}</th>
                        @foreach ($providers as $provider)
                            @php($cell = $row['cells'][$provider->id])
                            <td class="p-3 {{ $cell['best'] ? 'bg-emerald-50 font-semibold text-emerald-900' : '' }}">
                                {{ $cell['text'] }}
                                @if ($cell['best'])
                                    <span class="sr-only">(best)</span>
                                @endif
                            </td>
                        @endforeach
                    </tr>
                @endforeach

                @unless ($serviceRequest || $service)
                    <tr>
                        <th class="p-3 text-left align-top font-medium text-stone-500">Services and prices</th>
                        @foreach ($providers as $provider)
                            <td class="p-3 align-top">
                                @forelse ($provider->services as $offered)
                                    <div>{{ $offered->name }}: {{ \App\Support\Money::bdt($offered->pivot->price) }}</div>
                                @empty
                                    Not listed
                                @endforelse
                            </td>
                        @endforeach
                    </tr>
                @endunless
            </tbody>
        </table>
    </div>
@endsection
