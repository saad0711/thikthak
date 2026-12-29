@extends('layouts.app')

@section('title', 'My Quotations')

@section('content')
    <div class="flex flex-wrap items-center justify-between gap-4">
        <div>
            <h1 class="page-title">My Quotations</h1>
            <p class="mt-1 text-sm text-stone-600">Track all bids you have sent to customers, revise pending quotes, or withdraw offers.</p>
        </div>

        <a href="{{ route('provider.jobs.index') }}" class="btn-primary text-sm">
            Browse job board
        </a>
    </div>

    {{-- Status filter pills --}}
    <div class="mt-5 flex flex-wrap gap-2 text-sm">
        <a href="{{ route('provider.quotations.index') }}"
           class="rounded-full px-3.5 py-1.5 font-medium transition {{ $currentStatus === null ? 'bg-teal-700 text-white' : 'bg-white text-stone-700 border border-stone-200 hover:bg-stone-100' }}">
            All
        </a>
        @foreach (\App\Enums\QuotationStatus::cases() as $status)
            <a href="{{ route('provider.quotations.index', ['status' => $status->value]) }}"
               class="rounded-full px-3.5 py-1.5 font-medium transition {{ $currentStatus === $status ? 'bg-teal-700 text-white' : 'bg-white text-stone-700 border border-stone-200 hover:bg-stone-100' }}">
                {{ $status->label() }}
            </a>
        @endforeach
    </div>

    <div class="mt-6 space-y-4">
        @forelse ($quotations as $quotation)
            <article class="card flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
                <div class="space-y-1">
                    <div class="flex flex-wrap items-center gap-2">
                        <span class="inline-flex items-center rounded-full px-2.5 py-0.5 text-xs font-medium {{ $quotation->displayBadgeClasses() }}">
                            {{ $quotation->displayStatusLabel() }}
                        </span>
                        <span class="text-xs text-stone-500">
                            {{ $quotation->serviceRequest->service->category->name }} &middot; {{ $quotation->serviceRequest->service->name }}
                        </span>
                    </div>

                    <h2 class="text-lg font-semibold text-stone-900">
                        <a href="{{ route('provider.jobs.show', $quotation->serviceRequest) }}" class="hover:text-teal-700">
                            {{ $quotation->serviceRequest->title }}
                        </a>
                    </h2>

                    <div class="flex flex-wrap gap-x-5 gap-y-1 text-xs text-stone-600">
                        <span>Total: <strong class="text-stone-900">{{ $quotation->totalLabel() }}</strong></span>
                        <span>Duration: <strong>{{ rtrim(rtrim(number_format((float) $quotation->duration_hours, 2), '0'), '.') }} hrs</strong></span>
                        <span>Valid until: <strong>{{ $quotation->valid_until->format('j M Y') }}</strong></span>
                        <span>Area: <strong>{{ $quotation->serviceRequest->area_name }}</strong></span>
                    </div>
                </div>

                <div class="flex shrink-0 flex-wrap items-center gap-2">
                    <a href="{{ route('provider.jobs.show', $quotation->serviceRequest) }}" class="btn-secondary text-xs">View</a>

                    @if ($quotation->canBeRevised() && $profile->isVerified())
                        <a href="{{ route('provider.quotations.edit', $quotation) }}" class="btn-primary text-xs">Revise</a>
                    @endif

                    @if ($quotation->canBeWithdrawn())
                        <form method="POST" action="{{ route('provider.quotations.withdraw', $quotation) }}"
                              onsubmit="return confirm('Withdraw this quotation?')">
                            @csrf
                            @method('PATCH')
                            <button type="submit" class="btn-danger text-xs">Withdraw</button>
                        </form>
                    @endif
                </div>
            </article>
        @empty
            <div class="card py-10 text-center">
                <p class="text-sm text-stone-600">You haven't submitted any quotations matching this filter yet.</p>
                <a href="{{ route('provider.jobs.index') }}" class="link mt-2 inline-block text-sm">Browse open jobs</a>
            </div>
        @endforelse
    </div>

    <div class="mt-6">
        {{ $quotations->links() }}
    </div>
@endsection
