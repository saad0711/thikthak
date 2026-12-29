@extends('layouts.app')

@section('title', 'Review Dispute #'.$dispute->id)

{{-- F19, admin side: review evidence, move Open → Under Review, and resolve or reject. --}}
@section('content')
    @php($booking = $dispute->booking)

    <nav class="text-sm text-stone-500">
        <a href="{{ route('admin.disputes.index') }}" class="hover:text-stone-800">Dispute queue</a> /
        <span class="text-stone-800">Dispute #{{ $dispute->id }}</span>
    </nav>

    <div class="mt-3 flex flex-wrap items-start justify-between gap-4">
        <div>
            <h1 class="page-title">Dispute #{{ $dispute->id }} — {{ $booking->serviceRequest->service->name }}</h1>
            <p class="mt-1 text-sm text-stone-600">
                Booking #{{ $booking->id }} · Raised by {{ $dispute->raiser->name }} ({{ $dispute->raiser->role->value }}) on {{ $dispute->opened_at->format('j M Y, g:i a') }}
            </p>
        </div>
        <div class="flex items-center gap-2">
            @if ($dispute->isActive())
                <span class="rounded-full bg-rose-100 px-3 py-1 text-xs font-semibold text-rose-800">Payout frozen</span>
            @endif
            <x-status-badge :status="$dispute->status" class="text-sm" />
        </div>
    </div>

    <div class="mt-6 grid gap-6 lg:grid-cols-3">
        <div class="space-y-6 lg:col-span-2">
            <section class="card">
                <h2 class="font-semibold text-stone-900">Complaint Statement</h2>
                <p class="mt-2 whitespace-pre-line text-sm text-stone-700">{{ $dispute->reason }}</p>
            </section>

            <section class="card">
                <h2 class="font-semibold text-stone-900">Evidence Files ({{ $dispute->evidence->count() }})</h2>
                @if ($dispute->evidence->isEmpty())
                    <p class="mt-2 text-sm text-stone-500">No evidence files uploaded.</p>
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
                                    Open file
                                </a>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </section>

            {{-- Admin action panel --}}
            @if ($dispute->isActive())
                <section class="card space-y-5">
                    <div class="flex flex-wrap items-center justify-between gap-3">
                        <h2 class="font-semibold text-stone-900">Admin Resolution</h2>

                        @if ($dispute->status === \App\Enums\DisputeStatus::Open)
                            <form method="POST" action="{{ route('admin.disputes.review', $dispute) }}">
                                @csrf
                                <button type="submit" class="btn-secondary text-xs">Mark as Under Review</button>
                            </form>
                        @endif
                    </div>

                    <form method="POST" action="{{ route('admin.disputes.resolve', $dispute) }}" class="space-y-4">
                        @csrf

                        <div>
                            <label for="resolution_action" class="label">Decision *</label>
                            <select id="resolution_action" name="resolution_action" class="input" required>
                                <option value="">Choose outcome...</option>
                                @foreach (\App\Enums\DisputeResolutionAction::cases() as $action)
                                    <option value="{{ $action->value }}" @selected(old('resolution_action') === $action->value)>
                                        {{ $action->label() }}
                                    </option>
                                @endforeach
                            </select>
                            @error('resolution_action')
                                <p class="field-error">{{ $message }}</p>
                            @enderror
                        </div>

                        <div class="grid gap-4 sm:grid-cols-3">
                            <div>
                                <label for="refund_amount" class="label">Partial refund (BDT)</label>
                                <input id="refund_amount" name="refund_amount" type="number" step="1" min="1"
                                       max="{{ $settledPayment ? (int) $settledPayment->refundableAmount() - 1 : '' }}"
                                       value="{{ old('refund_amount') }}" class="input"
                                       placeholder="{{ $settledPayment ? 'Less than '.\App\Support\Money::bdt($settledPayment->refundableAmount()) : 'Only for partial refund' }}">
                                <p class="hint">Required only for Partial refund.</p>
                                @error('refund_amount')
                                    <p class="field-error">{{ $message }}</p>
                                @enderror
                            </div>

                            <div>
                                <label for="target_user_id" class="label">Party (Warning / Suspension)</label>
                                <select id="target_user_id" name="target_user_id" class="input">
                                    @foreach ($parties as $party)
                                        <option value="{{ $party->id }}" @selected((int) old('target_user_id', $defaultTargetId) === (int) $party->id)>
                                            {{ $party->name }} ({{ ucfirst($party->role->value) }})
                                        </option>
                                    @endforeach
                                </select>
                                @error('target_user_id')
                                    <p class="field-error">{{ $message }}</p>
                                @enderror
                            </div>

                            <div>
                                <label for="suspension_days" class="label">Suspension days</label>
                                <input id="suspension_days" name="suspension_days" type="number" min="1" max="365"
                                       value="{{ old('suspension_days', config('thikthak.disputes.default_suspension_days')) }}" class="input">
                                <p class="hint">Required for Account suspension.</p>
                                @error('suspension_days')
                                    <p class="field-error">{{ $message }}</p>
                                @enderror
                            </div>
                        </div>

                        <div>
                            <label for="resolution_reason" class="label">Decision note (sent to both parties) *</label>
                            <textarea id="resolution_reason" name="resolution_reason" rows="4" maxlength="1000" required class="input"
                                      placeholder="Explain the basis for this decision...">{{ old('resolution_reason') }}</textarea>
                            @error('resolution_reason')
                                <p class="field-error">{{ $message }}</p>
                            @enderror
                        </div>

                        <div class="flex justify-end">
                            <button type="submit" class="btn-primary">Confirm decision</button>
                        </div>
                    </form>
                </section>
            @else
                <section class="card border-emerald-200 bg-emerald-50/40 text-sm">
                    <h2 class="font-semibold text-stone-900">Closed Outcome</h2>
                    <p class="mt-2 font-medium text-stone-900">{{ $dispute->resolutionSummary() }}</p>
                    <p class="mt-1 whitespace-pre-line text-stone-700">{{ $dispute->resolution_reason }}</p>
                    <p class="mt-2 text-xs text-stone-500">
                        Resolved by {{ $dispute->resolver?->name ?? 'Admin' }} on {{ $dispute->resolved_at?->format('j M Y, g:i a') }}
                    </p>
                </section>
            @endif
        </div>

        <aside class="space-y-6 text-sm">
            <section class="card">
                <h2 class="font-semibold text-stone-900">Parties &amp; Booking</h2>
                <dl class="mt-3 space-y-2.5">
                    <div>
                        <dt class="text-stone-500">Customer</dt>
                        <dd class="font-medium">
                            <a href="{{ route('admin.users.show', $booking->customer) }}" class="link">{{ $booking->customer->name }}</a>
                        </dd>
                    </div>
                    <div>
                        <dt class="text-stone-500">Provider</dt>
                        <dd class="font-medium">
                            <a href="{{ route('admin.users.show', $booking->providerProfile->user) }}" class="link">{{ $booking->providerProfile->user->name }}</a>
                        </dd>
                    </div>
                    <div>
                        <dt class="text-stone-500">Booking status</dt>
                        <dd class="mt-0.5"><x-status-badge :status="$booking->status" /></dd>
                    </div>
                    <div>
                        <dt class="text-stone-500">Agreed price</dt>
                        <dd class="font-medium">{{ $booking->payableLabel() }}</dd>
                    </div>
                    <div>
                        <dt class="text-stone-500">Settled payment</dt>
                        <dd class="mt-0.5">
                            @if ($settledPayment)
                                {{ $settledPayment->amountLabel() }} · <x-status-badge :status="$settledPayment->status" />
                            @else
                                <span class="text-stone-500">Not paid yet</span>
                            @endif
                        </dd>
                    </div>
                </dl>
            </section>
        </aside>
    </div>
@endsection
