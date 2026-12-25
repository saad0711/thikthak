@extends('layouts.app')

@section('title', 'Raise a Dispute — Booking #'.$booking->id)

{{-- F19: Raise a complaint against a booking within 7 days, with optional evidence. --}}
@section('content')
    @php($backRoute = auth()->user()->isProvider() ? route('provider.bookings.show', $booking) : route('bookings.show', $booking))

    <nav class="text-sm text-stone-500">
        <a href="{{ $backRoute }}" class="hover:text-stone-800">Booking #{{ $booking->id }}</a> /
        <span class="text-stone-800">Raise a dispute</span>
    </nav>

    <h1 class="page-title mt-3">Raise a Dispute</h1>
    <p class="mt-1 text-sm text-stone-600">
        Explain what went wrong with this booking and attach any supporting photos or documents.
        While the dispute is open, payout for this booking is frozen and both parties are notified at every step.
    </p>

    <div class="mt-6 grid gap-6 lg:grid-cols-3">
        <form method="POST" action="{{ route('bookings.disputes.store', $booking) }}" enctype="multipart/form-data" class="card space-y-5 lg:col-span-2">
            @csrf

            <div>
                <label for="reason" class="label">What happened? *</label>
                <textarea id="reason" name="reason" rows="5" maxlength="2000" required class="input"
                          placeholder="Describe the issue clearly (missing work, property damage, payment issue, no-show, etc.)...">{{ old('reason') }}</textarea>
                <p class="hint">Minimum 15 characters. Both the other party and the reviewing admin will read this.</p>
                @error('reason')
                    <p class="field-error">{{ $message }}</p>
                @enderror
            </div>

            <div>
                <label for="evidence" class="label">Supporting evidence (optional, up to {{ config('thikthak.disputes.max_evidence_files') }} files)</label>
                <input id="evidence" name="evidence[]" type="file" multiple accept=".jpg,.jpeg,.png,.webp,.pdf" class="input">
                <p class="hint">JPG, PNG, WEBP images or PDF files, max {{ (int) (config('thikthak.disputes.max_evidence_kb') / 1024) }} MB each. Stored privately.</p>
                @error('evidence')
                    <p class="field-error">{{ $message }}</p>
                @enderror
                @error('evidence.*')
                    <p class="field-error">{{ $message }}</p>
                @enderror
            </div>

            <div>
                <label for="evidence_description" class="label">Evidence note (optional)</label>
                <input id="evidence_description" name="evidence_description" type="text" maxlength="500"
                       value="{{ old('evidence_description') }}" class="input"
                       placeholder="Brief caption describing the uploaded file(s)">
                @error('evidence_description')
                    <p class="field-error">{{ $message }}</p>
                @enderror
            </div>

            <div class="flex flex-wrap items-center justify-end gap-3 pt-2">
                <a href="{{ $backRoute }}" class="btn-secondary">Cancel</a>
                <button type="submit" class="btn-danger">Submit dispute</button>
            </div>
        </form>

        <aside class="space-y-4">
            <section class="card text-sm">
                <h2 class="font-semibold text-stone-900">Booking Summary</h2>
                <dl class="mt-3 space-y-2.5">
                    <div>
                        <dt class="text-stone-500">Service</dt>
                        <dd class="font-medium">{{ $booking->serviceRequest->service->name }}</dd>
                    </div>
                    <div>
                        <dt class="text-stone-500">Customer</dt>
                        <dd class="font-medium">{{ $booking->customer->name }}</dd>
                    </div>
                    <div>
                        <dt class="text-stone-500">Provider</dt>
                        <dd class="font-medium">{{ $booking->providerProfile->user->name }}</dd>
                    </div>
                    <div>
                        <dt class="text-stone-500">Agreed price</dt>
                        <dd class="font-medium">{{ $booking->payableLabel() }}</dd>
                    </div>
                    <div>
                        <dt class="text-stone-500">Status</dt>
                        <dd class="mt-0.5"><x-status-badge :status="$booking->status" /></dd>
                    </div>
                </dl>
            </section>

            <section class="card border-amber-200 bg-amber-50/70 text-xs text-amber-900">
                <h3 class="font-semibold">Dispute Policy</h3>
                <ul class="mt-1.5 list-disc space-y-1 pl-4">
                    <li>Complaints must be filed within {{ config('thikthak.disputes.window_days') }} days of the booking.</li>
                    <li>Only one open dispute is allowed per booking.</li>
                    <li>Provider payout is frozen until an admin resolves or rejects the ticket.</li>
                </ul>
            </section>
        </aside>
    </div>
@endsection
