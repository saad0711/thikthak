@extends('layouts.app')

@section('title', $serviceRequest->title . ' — Job Board')

@section('content')
    <nav class="text-sm text-stone-500">
        <a href="{{ route('provider.jobs.index') }}" class="hover:text-stone-800">Job board</a> /
        <span class="text-stone-800">{{ $serviceRequest->title }}</span>
    </nav>

    <div class="mt-3 flex flex-wrap items-start justify-between gap-4">
        <div>
            <h1 class="page-title">{{ $serviceRequest->title }}</h1>
            <p class="mt-1 text-sm text-stone-600">{{ $serviceRequest->service->category->name }} &middot; {{ $serviceRequest->service->name }}</p>
        </div>
        <x-status-badge :status="$serviceRequest->status" class="text-sm" />
    </div>

    <div class="mt-6 grid gap-6 lg:grid-cols-3">
        <div class="space-y-6 lg:col-span-2">
            <section class="card">
                <h2 class="font-semibold">Customer description</h2>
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

            {{-- Provider's submitted quotation on this request --}}
            @if ($existingQuote)
                <section class="card">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <h2 class="font-semibold">Your quotation</h2>
                        <span class="inline-flex items-center rounded-full px-2.5 py-0.5 text-xs font-medium {{ $existingQuote->displayBadgeClasses() }}">
                            {{ $existingQuote->displayStatusLabel() }}
                        </span>
                    </div>

                    <div class="mt-4 overflow-x-auto">
                        <table class="min-w-full divide-y divide-stone-200 text-sm">
                            <thead>
                                <tr class="text-left text-xs uppercase tracking-wider text-stone-500">
                                    <th class="py-2 pr-3">Type</th>
                                    <th class="py-2 pr-3">Description</th>
                                    <th class="py-2 pr-3 text-right">Qty</th>
                                    <th class="py-2 pr-3 text-right">Unit price</th>
                                    <th class="py-2 text-right">Subtotal</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-stone-100">
                                @foreach ($existingQuote->items as $item)
                                    <tr>
                                        <td class="py-2 pr-3">
                                            <span class="inline-flex rounded-full px-2 py-0.5 text-xs font-medium {{ $item->type->badgeClasses() }}">
                                                {{ $item->type->label() }}
                                            </span>
                                        </td>
                                        <td class="py-2 pr-3 text-stone-800">{{ $item->description }}</td>
                                        <td class="py-2 pr-3 text-right text-stone-600">{{ rtrim(rtrim(number_format((float) $item->quantity, 2), '0'), '.') }}</td>
                                        <td class="py-2 pr-3 text-right text-stone-600">{{ \App\Support\Money::bdt($item->unit_price) }}</td>
                                        <td class="py-2 text-right font-medium text-stone-900">{{ $item->subtotalLabel() }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                            <tfoot>
                                <tr class="border-t border-stone-200 font-semibold">
                                    <td colspan="4" class="py-3 text-right text-stone-700">Total quotation</td>
                                    <td class="py-3 text-right text-teal-700">{{ $existingQuote->totalLabel() }}</td>
                                </tr>
                            </tfoot>
                        </table>
                    </div>

                    <div class="mt-4 flex flex-wrap gap-x-6 gap-y-2 text-xs text-stone-600">
                        <span>Estimated duration: <strong>{{ rtrim(rtrim(number_format((float) $existingQuote->duration_hours, 2), '0'), '.') }} hrs</strong></span>
                        <span>Valid until: <strong>{{ $existingQuote->valid_until->format('j M Y') }}</strong></span>
                        @if ($existingQuote->submitted_at)
                            <span>Submitted: <strong>{{ $existingQuote->submitted_at->format('j M Y, g:i a') }}</strong></span>
                        @endif
                    </div>

                    @if ($existingQuote->notes)
                        <p class="mt-3 rounded-lg bg-stone-50 p-3 text-sm text-stone-700">{{ $existingQuote->notes }}</p>
                    @endif

                    <div class="mt-5 flex flex-wrap items-center gap-3">
                        @if ($existingQuote->canBeRevised() && $profile->isVerified())
                            <a href="{{ route('provider.quotations.edit', $existingQuote) }}" class="btn-primary text-xs">Revise quotation</a>
                        @endif
                        @if ($existingQuote->canBeWithdrawn())
                            <form method="POST" action="{{ route('provider.quotations.withdraw', $existingQuote) }}"
                                  onsubmit="return confirm('Withdraw this quotation?')">
                                @csrf
                                @method('PATCH')
                                <button type="submit" class="btn-danger text-xs">Withdraw quotation</button>
                            </form>
                        @endif
                    </div>
                </section>
            @endif
        </div>

        <aside class="space-y-6">
            <section class="card">
                <dl class="space-y-3 text-sm">
                    <div>
                        <dt class="text-stone-500">Customer</dt>
                        <dd class="font-medium">{{ $serviceRequest->customer->name }}</dd>
                    </div>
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
                </dl>
            </section>

            @if (! $activeQuote && $serviceRequest->canAcceptQuotes())
                @if ($profile->isVerified())
                    <a href="{{ route('provider.quotations.create', $serviceRequest) }}" class="btn-primary w-full">
                        Submit itemized quotation
                    </a>
                @else
                    <div class="card border-amber-300 bg-amber-50 text-sm text-amber-900">
                        Only verified providers can submit quotations.
                    </div>
                @endif
            @endif

            {{-- F12: ask the customer about the job. --}}
            @include('conversations.partials.start', ['label' => 'Message the customer', 'buttonClass' => 'btn-secondary w-full'])
        </aside>
    </div>
@endsection
