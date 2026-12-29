@extends('layouts.app')

@section('title', 'Smart Matching & Dispatch Weights')

{{-- F18: Admin configuration of MatchingWeights + live score breakdown inspector. --}}
@section('content')
    <div class="flex flex-wrap items-end justify-between gap-4">
        <div>
            <h1 class="page-title">Smart Matching &amp; Dispatch Engine</h1>
            <p class="mt-1 text-sm text-stone-600">
                Adjust the weights used to rank verified, online providers for F6 instant dispatch and F5 quotation suggestions.
                Weights are automatically normalized to 100%.
            </p>
        </div>

        <form method="POST" action="{{ route('admin.matching.reset') }}"
              onsubmit="return confirm('Reset all six matching weights to their default values?')">
            @csrf
            <button type="submit" class="btn-secondary text-sm">Reset to defaults</button>
        </form>
    </div>

    <div class="mt-6 grid gap-6 lg:grid-cols-3">
        {{-- Weights form --}}
        <section class="card lg:col-span-1">
            <h2 class="font-semibold text-stone-900">Ranking Weights</h2>
            <p class="mt-1 text-xs text-stone-500">
                Last updated {{ $weights->updated_at?->diffForHumans() ?? 'just now' }}
                @if ($weights->updatedBy)
                    by {{ $weights->updatedBy->name }}
                @endif
            </p>

            @php
                $fields = [
                    'distance_weight' => ['key' => 'distance', 'label' => 'Distance proximity', 'hint' => 'Closer providers score higher within their service radius.'],
                    'rating_weight' => ['key' => 'rating', 'label' => 'Average rating', 'hint' => 'Derived from visible customer reviews (1–5 stars).'],
                    'acceptance_weight' => ['key' => 'acceptance', 'label' => 'Acceptance rate', 'hint' => 'Share of instant job offers accepted vs declined/expired.'],
                    'response_weight' => ['key' => 'response', 'label' => 'Response time', 'hint' => 'Faster first responses to jobs score higher.'],
                    'reliability_weight' => ['key' => 'reliability', 'label' => 'Reliability score', 'hint' => 'Share of bookings NOT cancelled by the provider (F7).'],
                    'workload_weight' => ['key' => 'workload', 'label' => 'Low current workload', 'hint' => 'Providers with fewer active bookings score higher.'],
                ];
            @endphp

            <form method="POST" action="{{ route('admin.matching.update') }}" class="mt-4 space-y-4">
                @csrf
                @method('PUT')

                @foreach ($fields as $column => $meta)
                    <div>
                        <div class="flex items-center justify-between">
                            <label for="{{ $column }}" class="label mb-0">{{ $meta['label'] }}</label>
                            <span class="text-xs font-semibold text-teal-700">
                                Effective: {{ round($normalized[$meta['key']] * 100, 1) }}%
                            </span>
                        </div>
                        <input id="{{ $column }}" name="{{ $column }}" type="number" step="0.01" min="0" max="1"
                               value="{{ old($column, number_format((float) $weights->{$column}, 2, '.', '')) }}"
                               class="input mt-1" required>
                        <p class="hint">{{ $meta['hint'] }}</p>
                        @error($column)
                            <p class="field-error">{{ $message }}</p>
                        @enderror
                    </div>
                @endforeach

                <button type="submit" class="btn-primary w-full">Save matching weights</button>
            </form>
        </section>

        {{-- Live Score Breakdown Inspector --}}
        <section class="card lg:col-span-2">
            <div class="flex flex-wrap items-end justify-between gap-3">
                <div>
                    <h2 class="font-semibold text-stone-900">Score Breakdown Inspector</h2>
                    <p class="mt-0.5 text-xs text-stone-500">
                        Inspect eligible verified, online providers and their exact weighted score contributions for any request.
                    </p>
                </div>

                @if ($sampleRequests->isNotEmpty())
                    <form method="GET" action="{{ route('admin.matching.edit') }}" class="flex items-center gap-2">
                        <label for="request" class="sr-only">Service request</label>
                        <select id="request" name="request" class="input text-xs" onchange="this.form.submit()">
                            @foreach ($sampleRequests as $req)
                                <option value="{{ $req->id }}" @selected($selectedRequest && $selectedRequest->id === $req->id)>
                                    #{{ $req->id }} · {{ \Illuminate\Support\Str::limit($req->title, 34) }} ({{ $req->area_name }})
                                </option>
                            @endforeach
                        </select>
                        <button type="submit" class="btn-secondary text-xs">Inspect</button>
                    </form>
                @endif
            </div>

            @if (! $selectedRequest)
                <p class="mt-6 text-sm text-stone-600">No service requests exist yet to inspect.</p>
            @else
                <div class="mt-4 rounded-lg border border-stone-200 bg-stone-50 px-4 py-3 text-xs text-stone-700">
                    <strong>Request #{{ $selectedRequest->id }}:</strong> {{ $selectedRequest->title }}
                    &middot; Service: <strong>{{ $selectedRequest->service->name }}</strong>
                    &middot; Area: <strong>{{ $selectedRequest->area_name }}</strong>
                </div>

                @if ($rankedCandidates->isEmpty())
                    <p class="mt-6 text-sm text-stone-600">
                        No verified, online providers offering <strong>{{ $selectedRequest->service->name }}</strong> currently cover <strong>{{ $selectedRequest->area_name }}</strong>.
                    </p>
                @else
                    <div class="mt-4 space-y-4">
                        @foreach ($rankedCandidates as $rankIndex => $candidate)
                            @php($profile = $candidate['profile'])
                            <div class="rounded-xl border border-stone-200 p-4">
                                <div class="flex flex-wrap items-center justify-between gap-2">
                                    <div class="flex flex-wrap items-center gap-2">
                                        <span class="inline-flex size-6 items-center justify-center rounded-full bg-teal-700 text-xs font-bold text-white">
                                            {{ $rankIndex + 1 }}
                                        </span>
                                        <a href="{{ route('providers.show', $profile) }}" class="font-semibold text-stone-900 hover:text-teal-700">
                                            {{ $profile->user->name }}
                                        </a>
                                        <span class="text-xs text-stone-500">({{ $profile->area_name }})</span>
                                    </div>
                                    <span class="rounded-full bg-teal-100 px-3 py-0.5 text-sm font-bold text-teal-800">
                                        Score: {{ number_format($candidate['score'], 4) }} ({{ $candidate['breakdown']['percentage'] }}%)
                                    </span>
                                </div>

                                <div class="mt-3 overflow-x-auto">
                                    <table class="min-w-full divide-y divide-stone-200 text-xs">
                                        <thead>
                                            <tr class="text-left text-stone-500">
                                                <th class="py-1.5 pr-3">Criterion</th>
                                                <th class="py-1.5 pr-3">Measured Value</th>
                                                <th class="py-1.5 pr-3 text-right">Factor (0–1)</th>
                                                <th class="py-1.5 pr-3 text-right">Weight</th>
                                                <th class="py-1.5 text-right">Contribution</th>
                                            </tr>
                                        </thead>
                                        <tbody class="divide-y divide-stone-100">
                                            @foreach ($candidate['breakdown']['factors'] as $factor)
                                                <tr>
                                                    <td class="py-1.5 pr-3 font-medium text-stone-800">{{ $factor['label'] }}</td>
                                                    <td class="py-1.5 pr-3 text-stone-600">{{ $factor['raw_label'] }}</td>
                                                    <td class="py-1.5 pr-3 text-right font-mono text-stone-700">{{ number_format($factor['factor'], 2) }}</td>
                                                    <td class="py-1.5 pr-3 text-right font-mono text-stone-700">{{ $factor['weight_percent'] }}%</td>
                                                    <td class="py-1.5 text-right font-mono font-semibold text-teal-700">+{{ number_format($factor['contribution'], 4) }}</td>
                                                </tr>
                                            @endforeach
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        @endforeach
                    </div>
                @endif
            @endif
        </section>
    </div>

    {{-- Recent Dispatch Audits --}}
    <section class="card mt-6">
        <h2 class="font-semibold text-stone-900">Recent Instant Dispatch Offers</h2>
        <p class="mt-0.5 text-xs text-stone-500">Recorded match scores and ranks sent by F6 using F18 MatchingWeights.</p>

        @if ($recentDispatches->isEmpty())
            <p class="mt-4 text-sm text-stone-500">No instant dispatch offers have been sent yet.</p>
        @else
            <div class="mt-4 overflow-x-auto">
                <table class="min-w-full divide-y divide-stone-200 text-sm">
                    <thead>
                        <tr class="text-left text-xs uppercase tracking-wider text-stone-500">
                            <th class="py-2 pr-4">Request</th>
                            <th class="py-2 pr-4">Provider</th>
                            <th class="py-2 pr-4">Attempt / Rank</th>
                            <th class="py-2 pr-4">Distance</th>
                            <th class="py-2 pr-4">Match Score</th>
                            <th class="py-2 pr-4">Weights ID</th>
                            <th class="py-2">Status</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-stone-100">
                        @foreach ($recentDispatches as $offer)
                            <tr>
                                <td class="py-2.5 pr-4 font-medium text-stone-900">{{ $offer->serviceRequest->service->name }} ({{ $offer->serviceRequest->area_name }})</td>
                                <td class="py-2.5 pr-4 text-stone-700">{{ $offer->providerProfile->user->name }}</td>
                                <td class="py-2.5 pr-4 text-stone-600">Round {{ $offer->attempt_number }}, #{{ $offer->rank }}</td>
                                <td class="py-2.5 pr-4 text-stone-600">{{ number_format((float) $offer->distance_km, 2) }} km</td>
                                <td class="py-2.5 pr-4 font-mono font-semibold text-teal-700">{{ number_format((float) $offer->match_score, 4) }}</td>
                                <td class="py-2.5 pr-4 text-xs text-stone-500">{{ $offer->matching_weights_id ? '#' . $offer->matching_weights_id : '—' }}</td>
                                <td class="py-2.5"><x-status-badge :status="$offer->status" /></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </section>
@endsection
