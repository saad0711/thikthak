@extends('layouts.app')

@section('title', $serviceRequest->title)

@section('content')
    <nav class="text-sm text-stone-500">
        <a href="{{ route('requests.index') }}" class="hover:text-stone-800">My requests</a> /
        <span class="text-stone-800">{{ $serviceRequest->title }}</span>
    </nav>

    <div class="mt-3 flex flex-wrap items-start justify-between gap-4">
        <div>
            <h1 class="page-title">{{ $serviceRequest->title }}</h1>
            <p class="mt-1 text-sm text-stone-600">{{ $serviceRequest->service->category->name }} · {{ $serviceRequest->service->name }}</p>
        </div>
        <x-status-badge :status="$serviceRequest->status" class="text-sm" />
    </div>

    <div class="mt-6 grid gap-6 lg:grid-cols-3">
        <div class="space-y-6 lg:col-span-2">
            <section class="card">
                <h2 class="font-semibold">Description</h2>
                <p class="mt-2 whitespace-pre-line text-sm text-stone-700">{{ $serviceRequest->description }}</p>
            </section>

            @if ($serviceRequest->photos->isNotEmpty())
                <section class="card">
                    <h2 class="font-semibold">Photos</h2>
                    <div class="mt-3 grid grid-cols-2 gap-3 sm:grid-cols-3">
                        @foreach ($serviceRequest->photos as $photo)
                            <a href="{{ $photo->url() }}" target="_blank" rel="noopener">
                                <img src="{{ $photo->url() }}" alt="Photo {{ $loop->iteration }} of the job" class="aspect-square w-full rounded-lg object-cover">
                            </a>
                        @endforeach
                    </div>
                </section>
            @endif

            {{-- F5: Booking summary if a quotation was accepted --}}
            @if ($serviceRequest->booking)
                <section class="card border-emerald-200 bg-emerald-50/50">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <h2 class="font-semibold text-emerald-900">Confirmed Booking #{{ $serviceRequest->booking->id }}</h2>
                        <span class="inline-flex items-center rounded-full px-2.5 py-0.5 text-xs font-medium {{ $serviceRequest->booking->status->badgeClasses() }}">
                            {{ $serviceRequest->booking->status->label() }}
                        </span>
                    </div>
                    <p class="mt-2 text-sm text-emerald-900">
                        Provider:
                        <a href="{{ route('providers.show', $serviceRequest->booking->providerProfile) }}" class="font-semibold underline">
                            {{ $serviceRequest->booking->providerProfile->user->name }}
                        </a>
                        &middot; Agreed price: <strong>{{ $serviceRequest->booking->payableLabel() }}</strong>
                    </p>
                </section>
            @endif

            {{-- F5: Quotations received from providers (only for requests posted for quotes) --}}
            @if ($serviceRequest->request_mode === \App\Enums\ServiceRequestMode::Quote)
            <section class="card">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <h2 class="font-semibold">Quotations Received ({{ $serviceRequest->quotations->count() }})</h2>

                    {{-- F3: compare the providers who quoted (up to 4, newest quotes first). --}}
                    @php($quotedProviders = $serviceRequest->quotations->sortByDesc('id')->pluck('provider_profile_id')->unique()->take(\App\Http\Controllers\ProviderComparisonController::MAX))
                    @if ($quotedProviders->count() >= \App\Http\Controllers\ProviderComparisonController::MIN)
                        <a href="{{ route('providers.compare', ['providers' => $quotedProviders->implode(','), 'request' => $serviceRequest->id]) }}" class="btn-secondary text-xs">
                            Compare {{ $quotedProviders->count() === $serviceRequest->quotations->pluck('provider_profile_id')->unique()->count() ? 'these' : 'the latest '.$quotedProviders->count() }} providers
                        </a>
                    @endif
                </div>

                @if ($serviceRequest->quotations->isEmpty())
                    <p class="mt-2 text-sm text-stone-500">No providers have submitted quotations yet. Verified providers in your area will appear here once they bid.</p>
                @else
                    <div class="mt-4 space-y-4">
                        @foreach ($serviceRequest->quotations as $quote)
                            <div class="rounded-xl border border-stone-200 p-4 {{ $quote->status === \App\Enums\QuotationStatus::Accepted ? 'border-emerald-300 bg-emerald-50/30' : '' }}">
                                <div class="flex flex-wrap items-start justify-between gap-3">
                                    <div>
                                        <div class="flex flex-wrap items-center gap-2">
                                            <a href="{{ route('providers.show', $quote->providerProfile) }}" class="font-semibold text-stone-900 hover:text-teal-700">
                                                {{ $quote->providerProfile->user->name }}
                                            </a>
                                            <span class="inline-flex items-center rounded-full px-2.5 py-0.5 text-xs font-medium {{ $quote->displayBadgeClasses() }}">
                                                {{ $quote->displayStatusLabel() }}
                                            </span>
                                        </div>
                                        <p class="mt-1 text-xs text-stone-500">
                                            Duration: {{ rtrim(rtrim(number_format((float) $quote->duration_hours, 2), '0'), '.') }} hrs
                                            &middot; Valid until {{ $quote->valid_until->format('j M Y') }}
                                        </p>
                                    </div>

                                    <div class="text-right">
                                        <span class="text-lg font-bold text-teal-700">{{ $quote->totalLabel() }}</span>
                                    </div>
                                </div>

                                <div class="mt-3 overflow-x-auto">
                                    <table class="min-w-full divide-y divide-stone-200 text-xs">
                                        <thead>
                                            <tr class="text-left text-stone-500">
                                                <th class="py-1.5 pr-2">Type</th>
                                                <th class="py-1.5 pr-2">Item</th>
                                                <th class="py-1.5 pr-2 text-right">Qty</th>
                                                <th class="py-1.5 pr-2 text-right">Unit price</th>
                                                <th class="py-1.5 text-right">Subtotal</th>
                                            </tr>
                                        </thead>
                                        <tbody class="divide-y divide-stone-100">
                                            @foreach ($quote->items as $item)
                                                <tr>
                                                    <td class="py-1.5 pr-2">
                                                        <span class="inline-flex rounded px-1.5 py-0.5 text-[11px] font-medium {{ $item->type->badgeClasses() }}">
                                                            {{ $item->type->label() }}
                                                        </span>
                                                    </td>
                                                    <td class="py-1.5 pr-2 text-stone-800">{{ $item->description }}</td>
                                                    <td class="py-1.5 pr-2 text-right text-stone-600">{{ rtrim(rtrim(number_format((float) $item->quantity, 2), '0'), '.') }}</td>
                                                    <td class="py-1.5 pr-2 text-right text-stone-600">{{ \App\Support\Money::bdt($item->unit_price) }}</td>
                                                    <td class="py-1.5 text-right font-medium text-stone-900">{{ $item->subtotalLabel() }}</td>
                                                </tr>
                                            @endforeach
                                        </tbody>
                                    </table>
                                </div>

                                @if ($quote->notes)
                                    <p class="mt-2 rounded bg-stone-50 px-3 py-2 text-xs text-stone-700">{{ $quote->notes }}</p>
                                @endif

                                {{-- F12: ask this provider a question before deciding. --}}
                                @include('conversations.partials.start', [
                                    'providerId' => $quote->providerProfile->user_id,
                                    'label' => 'Message '.$quote->providerProfile->user->name,
                                    'class' => 'mt-3',
                                ])

                                @if ($quote->canBeAccepted())
                                    <div class="mt-4 flex flex-wrap items-center justify-end gap-2">
                                        <form method="POST" action="{{ route('requests.quotes.reject', [$serviceRequest, $quote]) }}"
                                              onsubmit="return confirm('Reject this quotation?')">
                                            @csrf
                                            <button type="submit" class="btn-secondary text-xs">Reject</button>
                                        </form>
                                        <form method="POST" action="{{ route('requests.quotes.accept', [$serviceRequest, $quote]) }}"
                                              onsubmit="return confirm('Accept this quotation for {{ $quote->totalLabel() }}? Other pending quotes will be automatically rejected.')">
                                            @csrf
                                            <button type="submit" class="btn-primary text-xs">Accept quotation</button>
                                        </form>
                                    </div>
                                @endif
                            </div>
                        @endforeach
                    </div>
                @endif
            </section>

            {{-- F18: Smart Matching suggested providers for this quote request --}}
            @if ($serviceRequest->canAcceptQuotes() && isset($suggestedProviders) && $suggestedProviders->isNotEmpty())
                <section class="card">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <div>
                            <h2 class="font-semibold">Suggested Providers (Smart Match)</h2>
                            <p class="mt-0.5 text-xs text-stone-500">Verified, online providers in your area ranked by match score.</p>
                        </div>
                    </div>

                    <div class="mt-4 space-y-3">
                        @foreach ($suggestedProviders as $match)
                            @php($suggestedProfile = $match['profile'])
                            <div class="rounded-xl border border-stone-200 p-4">
                                <div class="flex flex-wrap items-start justify-between gap-3">
                                    <div>
                                        <div class="flex flex-wrap items-center gap-2">
                                            <a href="{{ route('providers.show', $suggestedProfile) }}" class="font-semibold text-stone-900 hover:text-teal-700">
                                                {{ $suggestedProfile->user->name }}
                                            </a>
                                            <x-verified-badge :profile="$suggestedProfile" />
                                            <span class="rounded-full bg-teal-100 px-2.5 py-0.5 text-xs font-semibold text-teal-800">
                                                Match {{ $match['breakdown']['percentage'] }}%
                                            </span>
                                        </div>
                                        <p class="mt-1 text-xs text-stone-500">
                                            {{ \App\Support\GeoDistance::label($match['distance']) }} &middot;
                                            Listed price: {{ \App\Support\Money::bdt($suggestedProfile->priceFor($serviceRequest->service_id)) }} &middot;
                                            {{ $suggestedProfile->averageRating() !== null ? number_format($suggestedProfile->averageRating(), 1).' ★' : 'No ratings yet' }}
                                        </p>
                                    </div>

                                    <div class="flex flex-wrap items-center gap-2">
                                        <a href="{{ route('providers.show', $suggestedProfile) }}" class="btn-secondary text-xs">View profile</a>
                                        @include('conversations.partials.start', [
                                            'providerId' => $suggestedProfile->user_id,
                                            'label' => 'Message',
                                        ])
                                    </div>
                                </div>

                                <details class="mt-3 text-xs text-stone-600">
                                    <summary class="cursor-pointer font-medium text-teal-700 hover:underline">Inspect score breakdown</summary>
                                    <div class="mt-2 grid gap-2 rounded-lg bg-stone-50 p-3 sm:grid-cols-2 lg:grid-cols-3">
                                        @foreach ($match['breakdown']['factors'] as $factor)
                                            <div class="rounded border border-stone-200 bg-white px-2.5 py-2">
                                                <div class="flex items-center justify-between font-medium text-stone-800">
                                                    <span>{{ $factor['label'] }}</span>
                                                    <span>{{ round($factor['weight'] * 100) }}%</span>
                                                </div>
                                                <div class="mt-0.5 text-stone-500">{{ $factor['raw_label'] }}</div>
                                                <div class="mt-0.5 font-mono text-[11px] text-teal-700">
                                                    {{ number_format($factor['factor'], 2) }} &rarr; +{{ number_format($factor['contribution'], 4) }}
                                                </div>
                                            </div>
                                        @endforeach
                                    </div>
                                </details>
                            </div>
                        @endforeach
                    </div>
                </section>
            @endif
            @endif
        </div>

        <aside class="space-y-6">
            <section class="card">
                <dl class="space-y-3 text-sm">
                    <div>
                        <dt class="text-stone-500">Budget</dt>
                        <dd class="font-medium">{{ $serviceRequest->budgetLabel() }}</dd>
                    </div>
                    <div>
                        <dt class="text-stone-500">Needed by</dt>
                        <dd class="font-medium">{{ $serviceRequest->deadline->format('l, j F Y') }}</dd>
                    </div>
                    <div>
                        <dt class="text-stone-500">Area</dt>
                        <dd class="font-medium">{{ $serviceRequest->area_name }}</dd>
                    </div>
                    <div>
                        <dt class="text-stone-500">Posted</dt>
                        <dd class="font-medium">{{ $serviceRequest->created_at->format('j M Y, g:i a') }}</dd>
                    </div>
                    @if ($serviceRequest->cancelled_at)
                        <div>
                            <dt class="text-stone-500">Cancelled</dt>
                            <dd class="font-medium">{{ $serviceRequest->cancelled_at->format('j M Y, g:i a') }}</dd>
                            @if ($serviceRequest->cancel_reason)
                                <dd class="mt-1 text-stone-600">"{{ $serviceRequest->cancel_reason }}"</dd>
                            @endif
                        </div>
                    @endif
                </dl>
            </section>

            {{-- F6: an instant job still looking for a provider links to its waiting page. --}}
            @if ($serviceRequest->isInstant() && ! $serviceRequest->booking)
                <section class="card text-sm">
                    <h2 class="font-semibold">{{ $serviceRequest->request_mode->label() }}</h2>
                    <a href="{{ route('instant.show', $serviceRequest) }}" class="link mt-2 inline-block">See its status</a>
                </section>
            @endif

            {{-- F7: a request booked straight into a provider's slot links to its booking. --}}
            @if ($serviceRequest->booking)
                <section class="card text-sm">
                    <h2 class="font-semibold">{{ $serviceRequest->request_mode->label() }}</h2>
                    <p class="mt-1 text-stone-600">{{ $serviceRequest->booking->timeLabel() }}</p>
                    <a href="{{ route('bookings.show', $serviceRequest->booking) }}" class="link mt-2 inline-block">View the booking</a>
                </section>
            @endif

            @if ($serviceRequest->isEditable())
                <a href="{{ route('requests.edit', $serviceRequest) }}" class="btn-secondary w-full">Edit request</a>
            @endif

            @if ($serviceRequest->canBeCancelled())
                <form method="POST" action="{{ route('requests.cancel', $serviceRequest) }}" class="card space-y-3"
                      onsubmit="return confirm('Cancel this request? Providers will no longer see it.')">
                    @csrf
                    <h2 class="font-semibold">Cancel this request</h2>
                    <x-textarea label="Reason (optional)" name="cancel_reason" rows="2" maxlength="500" />
                    <button type="submit" class="btn-danger w-full">Cancel request</button>
                </form>
            @endif
        </aside>
    </div>
@endsection
