@extends('layouts.app')

@section('title', 'Finding a provider')

{{-- F6: the customer's waiting page while the job goes out to nearby providers. --}}
@section('content')
    @php($status = $serviceRequest->status)

    <nav class="text-sm text-stone-500">
        <a href="{{ route('requests.index') }}" class="hover:text-stone-800">My requests</a> /
        <span class="text-stone-800">Instant job</span>
    </nav>

    <div class="mt-3 max-w-2xl space-y-6">
        <div class="flex flex-wrap items-start justify-between gap-3">
            <div>
                <h1 class="page-title">{{ $serviceRequest->service->name }} in {{ $serviceRequest->area_name }}</h1>
                <p class="mt-1 text-sm text-stone-600">{{ $serviceRequest->description }}</p>
            </div>
            <x-status-badge :status="$status" class="text-sm" />
        </div>

        @if ($status === \App\Enums\ServiceRequestStatus::Open)
            <section class="card space-y-4" id="waiting">
                <div class="flex items-center gap-3">
                    <span class="relative flex size-3">
                        <span class="absolute inline-flex size-full animate-ping rounded-full bg-teal-400 opacity-75 motion-reduce:hidden"></span>
                        <span class="relative inline-flex size-3 rounded-full bg-teal-600"></span>
                    </span>
                    <h2 class="font-semibold">Finding a provider…</h2>
                </div>
                <p class="text-sm text-stone-700">
                    Round {{ $attempt }}: sent to {{ $offeredNow }} nearby {{ Str::plural('provider', $offeredNow) }}
                    within {{ rtrim(rtrim(number_format($farthestKm, 1), '0'), '.') }} km. The first to accept gets the job.
                </p>
                <p class="text-sm text-stone-600">
                    Next round in <span class="font-medium tabular-nums" id="countdown" data-expires="{{ $expiresAt?->toIso8601String() }}">{{ gmdate('i:s', max(0, (int) now()->diffInSeconds($expiresAt, false))) }}</span>
                    if nobody accepts. {{ $offeredTotal }} {{ Str::plural('provider', $offeredTotal) }} asked so far.
                </p>
                <p class="text-sm text-stone-500">Estimated price: {{ $serviceRequest->budgetLabel() }}. The provider who accepts charges their listed price.</p>

                <form method="POST" action="{{ route('instant.cancel', $serviceRequest) }}">
                    @csrf
                    <button type="submit" class="btn-secondary">Cancel the job</button>
                </form>
            </section>

            <script>
                // Check again every few seconds: the page moves to the booking once a provider accepts.
                (function () {
                    var el = document.getElementById('countdown');
                    var expires = Date.parse(el.dataset.expires);
                    function tick() {
                        var left = Math.max(0, Math.round((expires - Date.now()) / 1000));
                        el.textContent = String(Math.floor(left / 60)).padStart(2, '0') + ':' + String(left % 60).padStart(2, '0');
                    }
                    tick();
                    setInterval(tick, 1000);
                    setTimeout(function () { window.location.reload(); }, 4000);
                })();
            </script>
        @elseif ($status === \App\Enums\ServiceRequestStatus::Cancelled)
            <section class="card text-sm">
                <h2 class="font-semibold">You cancelled this job</h2>
                <p class="mt-1 text-stone-600">No provider will come. You can ask again any time.</p>
                <a href="{{ route('instant.create', ['service' => $serviceRequest->service_id]) }}" class="btn-primary mt-4">Ask again</a>
            </section>
        @elseif ($status === \App\Enums\ServiceRequestStatus::Expired)
            <section class="card text-sm">
                <h2 class="font-semibold">No provider could take it right now</h2>
                <p class="mt-1 text-stone-600">We asked {{ $offeredTotal }} nearby {{ Str::plural('provider', $offeredTotal) }}, but nobody accepted in time.</p>
                <div class="mt-4 flex flex-wrap gap-3">
                    <a href="{{ route('providers.index', ['service' => $serviceRequest->service_id, 'area' => $serviceRequest->area_name]) }}" class="btn-primary">Book a slot instead</a>
                    <a href="{{ route('instant.create', ['service' => $serviceRequest->service_id]) }}" class="btn-secondary">Try again</a>
                </div>
            </section>
        @endif
    </div>
@endsection
