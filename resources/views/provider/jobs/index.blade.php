@extends('layouts.app')

@section('title', 'Job Board')

@section('content')
    <div class="flex flex-wrap items-center justify-between gap-4">
        <div>
            <h1 class="page-title">Job Board</h1>
            <p class="mt-1 text-sm text-stone-600">Browse open customer requests matching your services and area, and submit itemized quotations.</p>
        </div>

        <a href="{{ route('provider.quotations.index') }}" class="btn-secondary text-sm">
            My quotations
        </a>
    </div>

    @if (! $profile->isVerified())
        <div class="mt-4 rounded-xl border border-amber-300 bg-amber-50 p-4 text-sm text-amber-900">
            <strong>Verification required:</strong> Only verified providers can submit quotations. You can browse jobs below while your KYC verification is pending.
        </div>
    @endif

    @if (! $hasProfileSetup && ! $showAll)
        <div class="mt-4 rounded-xl border border-sky-200 bg-sky-50 p-4 text-sm text-sky-900">
            Add your offered services and service area in
            <a href="{{ route('provider.profile.edit') }}" class="font-semibold underline">your profile</a>
            to see matching job requests automatically, or switch to "All open jobs" below.
        </div>
    @endif

    {{-- Filters --}}
    <form method="GET" action="{{ route('provider.jobs.index') }}" class="card mt-6 flex flex-wrap items-end gap-3">
        <div class="min-w-52 flex-1">
            <label for="q" class="label">Search requests</label>
            <input id="q" type="search" name="q" value="{{ $search }}" placeholder="Keyword or area..." class="input">
        </div>

        <div>
            <label for="scope" class="label">Show</label>
            <select id="scope" name="scope" class="input">
                <option value="matching" @selected(! $showAll)>Matching my services &amp; area</option>
                <option value="all" @selected($showAll)>All open requests</option>
            </select>
        </div>

        <button type="submit" class="btn-primary">Filter</button>
        @if ($search !== '' || $showAll)
            <a href="{{ route('provider.jobs.index') }}" class="btn-secondary">Reset</a>
        @endif
    </form>

    {{-- Request list --}}
    <div class="mt-6 space-y-4">
        @forelse ($serviceRequests as $req)
            @php
                $myQuote = $myQuotes->get($req->id);
            @endphp
            <article class="card flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
                <div class="space-y-1.5">
                    <div class="flex flex-wrap items-center gap-2">
                        <span class="text-xs font-medium text-teal-700">{{ $req->service->category->name }} &middot; {{ $req->service->name }}</span>
                        <x-status-badge :status="$req->status" />
                        @if ($myQuote)
                            <span class="inline-flex items-center rounded-full px-2.5 py-0.5 text-xs font-medium {{ $myQuote->displayBadgeClasses() }}">
                                Your quote: {{ $myQuote->displayStatusLabel() }} ({{ $myQuote->totalLabel() }})
                            </span>
                        @endif
                    </div>

                    <h2 class="text-lg font-semibold text-stone-900">
                        <a href="{{ route('provider.jobs.show', $req) }}" class="hover:text-teal-700">{{ $req->title }}</a>
                    </h2>

                    <p class="line-clamp-2 text-sm text-stone-600">{{ $req->description }}</p>

                    <div class="flex flex-wrap gap-x-5 gap-y-1 pt-1 text-xs text-stone-500">
                        <span>Area: <strong class="text-stone-700">{{ $req->area_name }}</strong></span>
                        <span>Budget: <strong class="text-stone-700">{{ $req->budgetLabel() }}</strong></span>
                        <span>Deadline: <strong class="text-stone-700">{{ $req->deadline->format('j M Y') }}</strong></span>
                        <span>Active quotes: <strong class="text-stone-700">{{ $req->active_quotes_count }}</strong></span>
                    </div>
                </div>

                <div class="flex shrink-0 items-center gap-2">
                    <a href="{{ route('provider.jobs.show', $req) }}" class="btn-secondary text-xs">View details</a>
                    @if ($profile->isVerified() && (! $myQuote || ! $myQuote->isActive()) && $req->canAcceptQuotes())
                        <a href="{{ route('provider.quotations.create', $req) }}" class="btn-primary text-xs">Submit quote</a>
                    @elseif ($myQuote && $myQuote->canBeRevised())
                        <a href="{{ route('provider.quotations.edit', $myQuote) }}" class="btn-primary text-xs">Revise quote</a>
                    @endif
                </div>
            </article>
        @empty
            <div class="card py-10 text-center">
                <p class="text-sm text-stone-600">No open service requests match your filter right now.</p>
                @if (! $showAll)
                    <a href="{{ route('provider.jobs.index', ['scope' => 'all']) }}" class="link mt-2 inline-block text-sm">Browse all open requests</a>
                @endif
            </div>
        @endforelse
    </div>

    <div class="mt-6">
        {{ $serviceRequests->links() }}
    </div>
@endsection
