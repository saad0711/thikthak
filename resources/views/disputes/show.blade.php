@extends('layouts.app')

@section('title', 'Dispute #'.$dispute->id)

{{-- F19: Dispute ticket details, timeline, evidence uploads, and resolution outcome. --}}
@section('content')
    @php($booking = $dispute->booking)

    <nav class="text-sm text-stone-500">
        <a href="{{ route('disputes.index') }}" class="hover:text-stone-800">My disputes</a> /
        <span class="text-stone-800">Dispute #{{ $dispute->id }}</span>
    </nav>

    <div class="mt-3 flex flex-wrap items-start justify-between gap-4">
        <div>
            <h1 class="page-title">Dispute #{{ $dispute->id }} — {{ $booking->serviceRequest->service->name }}</h1>
            <p class="mt-1 text-sm text-stone-600">
                Booking #{{ $booking->id }} · Raised by {{ $dispute->raiser->name }} on {{ $dispute->opened_at->format('j M Y, g:i a') }}
            </p>
        </div>
        <div class="flex items-center gap-2">
            @if ($dispute->isActive())
                <span class="rounded-full bg-rose-100 px-3 py-1 text-xs font-semibold text-rose-800">Payout frozen</span>
            @endif
            <x-status-badge :status="$dispute->status" class="text-sm" />
        </div>
    </div>

    @if ($dispute->isActive())
        <div class="mt-4 rounded-xl border border-amber-300 bg-amber-50 p-4 text-sm text-amber-900">
            <strong>Payout Frozen:</strong> Earnings for booking #{{ $booking->id }} are on hold while this dispute is {{ strtolower($dispute->status->label()) }}. Both parties may upload supporting evidence below.
        </div>
    @endif

    <div class="mt-6 grid gap-6 lg:grid-cols-3">
        <div class="space-y-6 lg:col-span-2">
            <section class="card">
                <h2 class="font-semibold text-stone-900">Complaint Details</h2>
                <p class="mt-2 whitespace-pre-line text-sm text-stone-700">{{ $dispute->reason }}</p>
            </section>

            @if (! $dispute->isActive())
                <section class="card {{ $dispute->status === \App\Enums\DisputeStatus::Resolved ? 'border-emerald-200 bg-emerald-50/40' : 'border-stone-300 bg-stone-50' }}">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <h2 class="font-semibold text-stone-900">Admin Decision</h2>
                        @if ($dispute->resolution_action)
                            <span class="inline-flex items-center rounded-full px-2.5 py-0.5 text-xs font-medium {{ $dispute->resolution_action->badgeClasses() }}">
                                {{ $dispute->resolution_action->label() }}
                            </span>
                        @endif
                    </div>
                    <p class="mt-2 text-sm font-medium text-stone-900">{{ $dispute->resolutionSummary() }}</p>
                    <p class="mt-1 whitespace-pre-line text-sm text-stone-700">{{ $dispute->resolution_reason }}</p>
                    <p class="mt-2 text-xs text-stone-500">
                        Decided by {{ $dispute->resolver?->name ?? 'Admin' }} on {{ $dispute->resolved_at?->format('j M Y, g:i a') }}
                    </p>
                </section>
            @endif

            {{-- Evidence section --}}
            <section class="card">
                <h2 class="font-semibold text-stone-900">Evidence ({{ $dispute->evidence->count() }})</h2>

                @if ($dispute->evidence->isEmpty())
                    <p class="mt-2 text-sm text-stone-500">No evidence files have been uploaded yet.</p>
                @else
                    <ul class="mt-4 divide-y divide-stone-100">
                        @foreach ($dispute->evidence as $item)
                            <li class="flex flex-wrap items-center justify-between gap-3 py-3 text-sm">
                                <div>
                                    <p class="font-medium text-stone-900">{{ $item->original_name ?? basename($item->file_path) }}</p>
                                    @if ($item->description)
                                        <p class="text-xs text-stone-600">{{ $item->description }}</p>
                                    @endif
                                    <p class="text-xs text-stone-500">
                                        Uploaded by {{ $item->uploader->name }} · {{ $item->uploaded_at->format('j M Y, g:i a') }}
                                    </p>
                                </div>
                                <a href="{{ route('disputes.evidence.show', [$dispute, $item]) }}" target="_blank" rel="noopener" class="btn-secondary text-xs">
                                    View file
                                </a>
                            </li>
                        @endforeach
                    </ul>
                @endif

                @can('addEvidence', $dispute)
                    <form method="POST" action="{{ route('disputes.evidence.store', $dispute) }}" enctype="multipart/form-data"
                          class="mt-5 space-y-3 border-t border-stone-200 pt-4">
                        @csrf
                        <h3 class="text-sm font-semibold text-stone-800">Add supporting evidence</h3>
                        <div>
                            <label for="file" class="label text-xs">File (JPG, PNG, WEBP or PDF, max {{ (int) (config('thikthak.disputes.max_evidence_kb') / 1024) }} MB)</label>
                            <input id="file" name="file" type="file" accept=".jpg,.jpeg,.png,.webp,.pdf" required class="input text-xs">
                            @error('file')
                                <p class="field-error">{{ $message }}</p>
                            @enderror
                        </div>
                        <div>
                            <label for="description" class="label text-xs">Description (optional)</label>
                            <input id="description" name="description" type="text" maxlength="500" value="{{ old('description') }}" class="input text-xs"
                                   placeholder="Explain what this file shows">
                            @error('description')
                                <p class="field-error">{{ $message }}</p>
                            @enderror
                        </div>
                        <button type="submit" class="btn-primary text-xs">Upload evidence</button>
                    </form>
                @endcan
            </section>
        </div>

        <aside class="space-y-6">
            <section class="card text-sm">
                <h2 class="font-semibold text-stone-900">Ticket Timeline</h2>
                <ol class="mt-3 space-y-3 border-l-2 border-teal-200 pl-4">
                    <li>
                        <p class="font-medium text-stone-900">Opened</p>
                        <p class="text-xs text-stone-500">{{ $dispute->opened_at->format('j M Y, g:i a') }} · by {{ $dispute->raiser->name }}</p>
                    </li>
                    @if ($dispute->under_review_at)
                        <li>
                            <p class="font-medium text-stone-900">Under review</p>
                            <p class="text-xs text-stone-500">{{ $dispute->under_review_at->format('j M Y, g:i a') }}</p>
                        </li>
                    @endif
                    @if ($dispute->resolved_at)
                        <li>
                            <p class="font-medium text-stone-900">{{ $dispute->status->label() }}</p>
                            <p class="text-xs text-stone-500">{{ $dispute->resolved_at->format('j M Y, g:i a') }}</p>
                        </li>
                    @endif
                </ol>
            </section>

            <section class="card text-sm">
                <h2 class="font-semibold text-stone-900">Booking Info</h2>
                <dl class="mt-3 space-y-2.5">
                    <div>
                        <dt class="text-stone-500">Customer</dt>
                        <dd class="font-medium">{{ $booking->customer->name }}</dd>
                    </div>
                    <div>
                        <dt class="text-stone-500">Provider</dt>
                        <dd class="font-medium">{{ $booking->providerProfile->user->name }}</dd>
                    </div>
                    <div>
                        <dt class="text-stone-500">Booking amount</dt>
                        <dd class="font-medium">{{ $booking->payableLabel() }}</dd>
                    </div>
                    @if ($booking->settledPayment())
                        <div>
                            <dt class="text-stone-500">Payment status</dt>
                            <dd class="mt-0.5"><x-status-badge :status="$booking->settledPayment()->status" /></dd>
                        </div>
                    @endif
                </dl>
                <a href="{{ auth()->user()->isProvider() ? route('provider.bookings.show', $booking) : route('bookings.show', $booking) }}"
                   class="link mt-4 inline-block text-xs">
                    Back to booking #{{ $booking->id }} &rarr;
                </a>
            </section>
        </aside>
    </div>
@endsection
