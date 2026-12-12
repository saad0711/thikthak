@extends('layouts.app')

@section('title', 'Instant jobs')

{{-- F6, provider side: urgent jobs offered to you. The first provider to accept gets the job. --}}
@section('content')
    <div class="flex flex-wrap items-end justify-between gap-4">
        <div>
            <h1 class="page-title">Instant jobs</h1>
            <p class="mt-1 text-sm text-stone-600">Urgent jobs near you. The first provider to accept gets the job, so answer quickly.</p>
        </div>
        @unless ($profile->is_online)
            <p class="rounded-lg bg-amber-50 px-3 py-2 text-sm text-amber-800">You're offline, so no new instant jobs will come. Go online from your dashboard.</p>
        @endunless
    </div>

    <div class="mt-6 space-y-3">
        @forelse ($live as $offer)
            @php($job = $offer->serviceRequest)
            <article class="card border-teal-300 p-5">
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div class="min-w-0">
                        <h2 class="font-semibold text-stone-900">{{ $job->service->name }} in {{ $job->area_name }}</h2>
                        <p class="text-sm text-stone-600">
                            {{ rtrim(rtrim(number_format((float) $offer->distance_km, 1), '0'), '.') }} km away ·
                            your price {{ \App\Support\Money::bdt($profile->priceFor($job->service_id)) }} ·
                            start in about {{ config('thikthak.instant.arrival_minutes') }} min
                        </p>
                    </div>
                    <span class="rounded-full bg-amber-100 px-2.5 py-0.5 text-xs font-medium tabular-nums text-amber-800">
                        <span class="js-countdown" data-expires="{{ $offer->expires_at->toIso8601String() }}">{{ gmdate('i:s', $offer->secondsLeft()) }}</span> left
                    </span>
                </div>
                <p class="mt-3 whitespace-pre-line text-sm text-stone-700">{{ $job->description }}</p>
                <div class="mt-4 flex flex-wrap gap-3">
                    <form method="POST" action="{{ route('provider.instant.accept', $offer) }}">
                        @csrf
                        <button type="submit" class="btn-primary">Accept job</button>
                    </form>
                    <form method="POST" action="{{ route('provider.instant.decline', $offer) }}">
                        @csrf
                        <button type="submit" class="btn-secondary">Decline</button>
                    </form>
                </div>
            </article>
        @empty
            <div class="card text-center text-sm text-stone-600">
                No instant jobs waiting. New ones appear here automatically while you're online.
            </div>
        @endforelse
    </div>

    @if ($recent->isNotEmpty())
        <section class="mt-8">
            <h2 class="font-semibold">Recent offers</h2>
            <ul class="card mt-3 divide-y divide-stone-100 p-0">
                @foreach ($recent as $offer)
                    <li class="flex flex-wrap items-center justify-between gap-2 px-4 py-3 text-sm">
                        <span>{{ $offer->serviceRequest->service->name }} in {{ $offer->serviceRequest->area_name }}
                            <span class="text-stone-500">· {{ $offer->sent_at->format('j M, g:i a') }}</span></span>
                        <x-status-badge :status="$offer->status" />
                    </li>
                @endforeach
            </ul>
        </section>
    @endif

    <script>
        // Count down each offer. With no offers on screen, look for new ones every
        // 10 seconds; otherwise reload when the first offer runs out.
        (function () {
            var els = Array.prototype.slice.call(document.querySelectorAll('.js-countdown'));
            function tick() {
                var anyExpired = false;
                els.forEach(function (el) {
                    var left = Math.max(0, Math.round((Date.parse(el.dataset.expires) - Date.now()) / 1000));
                    el.textContent = String(Math.floor(left / 60)).padStart(2, '0') + ':' + String(left % 60).padStart(2, '0');
                    if (left === 0) { anyExpired = true; }
                });
                if (anyExpired) { window.location.reload(); }
            }
            tick();
            setInterval(tick, 1000);
            if (els.length === 0) { setTimeout(function () { window.location.reload(); }, 10000); }
        })();
    </script>
@endsection
