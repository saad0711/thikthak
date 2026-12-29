@extends('layouts.app')

@section('title', 'Analytics')

{{-- F20: the admin's KPI dashboard for a date range. --}}
@section('content')
    @php
        $money = fn ($amount) => \App\Support\Money::bdt($amount);
        $days = $report['daily'];
        $dayLabel = fn ($day) => $day['date']->format('j M');
    @endphp

    <div class="flex flex-wrap items-end justify-between gap-4">
        <div>
            <h1 class="page-title">Analytics</h1>
            <p class="mt-1 text-sm text-stone-600">{{ $from->format('j M Y') }} – {{ $to->format('j M Y') }} · {{ $days->count() }} days</p>
        </div>

        <form method="GET" action="{{ route('admin.analytics') }}" class="flex flex-wrap items-end gap-3">
            <div>
                <label for="from" class="label">From</label>
                <input id="from" name="from" type="date" class="input" value="{{ $from->toDateString() }}" max="{{ today()->toDateString() }}">
            </div>
            <div>
                <label for="to" class="label">To</label>
                <input id="to" name="to" type="date" class="input" value="{{ $to->toDateString() }}" max="{{ today()->toDateString() }}">
            </div>
            <button type="submit" class="btn-primary">Apply</button>
        </form>
    </div>

    @error('from')
        <p class="field-error mt-2">{{ $message }}</p>
    @enderror

    <nav class="mt-4 flex flex-wrap gap-2 text-sm" aria-label="Quick ranges">
        @foreach ($presets as $label => $length)
            @php
                $presetFrom = today()->subDays($length - 1)->toDateString();
                $isCurrent = $from->toDateString() === $presetFrom && $to->isToday();
            @endphp
            <a href="{{ route('admin.analytics', ['from' => $presetFrom, 'to' => today()->toDateString()]) }}"
               @class(['rounded-full px-3 py-1', 'bg-teal-700 text-white' => $isCurrent, 'border border-stone-300 bg-white text-stone-700 hover:bg-stone-100' => ! $isCurrent])>{{ $label }}</a>
        @endforeach
    </nav>

    <div class="mt-6 grid grid-cols-2 gap-4 lg:grid-cols-5">
        <div class="card p-4">
            <p class="text-sm text-stone-500">Bookings</p>
            <p class="mt-1 text-2xl font-semibold tabular-nums">{{ number_format($report['bookings']) }}</p>
            <p class="mt-1 text-xs text-stone-500">{{ $report['cancelled'] }} cancelled</p>
        </div>
        <div class="card p-4">
            <p class="text-sm text-stone-500">Transaction volume</p>
            <p class="mt-1 text-2xl font-semibold tabular-nums">{{ $money($report['volume']) }}</p>
            <p class="mt-1 text-xs text-stone-500">{{ $report['payments'] }} paid {{ Str::plural('payment', $report['payments']) }}</p>
        </div>
        <div class="card p-4">
            <p class="text-sm text-stone-500">Commission revenue</p>
            <p class="mt-1 text-2xl font-semibold tabular-nums text-teal-700">{{ $money($report['commission']) }}</p>
            <p class="mt-1 text-xs text-stone-500">{{ config('thikthak.payments.commission_percent') }}% of each payment</p>
        </div>
        <div class="card p-4">
            <p class="text-sm text-stone-500">Active providers</p>
            <p class="mt-1 text-2xl font-semibold tabular-nums">{{ number_format($report['active_providers']) }}</p>
            <p class="mt-1 text-xs text-stone-500">with at least one booking</p>
        </div>
        <div class="card p-4">
            <p class="text-sm text-stone-500">Cancellation rate</p>
            <p @class([
                'mt-1 text-2xl font-semibold tabular-nums',
                'text-rose-700' => $report['cancellation_rate'] >= 20,
                'text-amber-700' => $report['cancellation_rate'] >= 10 && $report['cancellation_rate'] < 20,
            ])>{{ rtrim(rtrim(number_format($report['cancellation_rate'], 1), '0'), '.') }}%</p>
            <p class="mt-1 text-xs text-stone-500">of bookings in the range</p>
        </div>
    </div>

    <div class="mt-6 grid gap-6 lg:grid-cols-2">
        <section class="card">
            <h2 class="font-semibold">Bookings per day</h2>
            <div class="mt-4">
                <x-bar-chart :points="$days->map(fn ($day) => ['label' => $dayLabel($day), 'value' => $day['bookings']])->all()"
                             aria-label="Bookings per day" />
            </div>
        </section>
        <section class="card">
            <h2 class="font-semibold">Transaction volume per day</h2>
            <div class="mt-4">
                <x-bar-chart :points="$days->map(fn ($day) => ['label' => $dayLabel($day), 'value' => $day['volume']])->all()"
                             :format="$money" aria-label="Transaction volume per day" />
            </div>
        </section>
    </div>

    <section class="card mt-6">
        <h2 class="font-semibold">Top categories</h2>
        <p class="mt-1 text-sm text-stone-600">By bookings in the range, cancellations left out.</p>
        @php
            $topCount = max(1, (int) ($report['top_categories']->max('bookings') ?? 1));
        @endphp
        <ul class="mt-4 space-y-3">
            @forelse ($report['top_categories'] as $category)
                <li class="grid grid-cols-[8rem_1fr_3rem] items-center gap-3 text-sm sm:grid-cols-[10rem_1fr_3rem]">
                    <span class="truncate font-medium">{{ $category['name'] }}</span>
                    <span class="h-3 rounded-full bg-stone-100">
                        <span class="block h-3 rounded-full bg-teal-600" style="width: {{ round(100 * $category['bookings'] / $topCount) }}%"></span>
                    </span>
                    <span class="text-right tabular-nums text-stone-600">{{ $category['bookings'] }}</span>
                </li>
            @empty
                <li class="text-sm text-stone-600">No bookings in this range.</li>
            @endforelse
        </ul>
    </section>
@endsection
