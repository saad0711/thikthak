@extends('layouts.app')

@section('title', 'Review verification')

@section('content')
    <div class="mx-auto max-w-3xl space-y-6">
        <div><a class="text-sm text-teal-700 underline" href="{{ route('admin.verifications.index') }}">Back to queue</a><h1 class="mt-2 text-2xl font-bold">Review verification</h1></div>
        <section class="rounded-xl border bg-white p-6 shadow-sm">
            <dl class="grid gap-4 sm:grid-cols-2"><div><dt class="text-sm text-stone-500">Provider</dt><dd class="font-medium">{{ $verificationRequest->providerProfile->user->name }}</dd></div><div><dt class="text-sm text-stone-500">Status</dt><dd class="font-medium capitalize">{{ $verificationRequest->status }}</dd></div></dl>
            <div class="mt-6 flex flex-wrap gap-3">
                <a class="btn-secondary" href="{{ route('verification-documents.show', [$verificationRequest, 'nid_front']) }}">NID front</a>
                <a class="btn-secondary" href="{{ route('verification-documents.show', [$verificationRequest, 'nid_back']) }}">NID back</a>
                @if ($verificationRequest->extra_document_path)<a class="btn-secondary" href="{{ route('verification-documents.show', [$verificationRequest, 'extra_document']) }}">Extra document</a>@endif
            </div>
        </section>
        @error('verification')<p class="field-error">{{ $message }}</p>@enderror
        @if ($verificationRequest->isPending())
            @if ($verificationRequest->hasTakenNid())<p class="rounded-lg bg-amber-50 px-4 py-3 text-sm text-amber-900">This NID is already verified on another account, so this request can't be approved.</p>@endif
            <div class="grid gap-6 md:grid-cols-2">
                <form method="POST" action="{{ route('admin.verifications.approve', $verificationRequest) }}" class="rounded-xl border border-emerald-200 bg-emerald-50 p-6">@csrf<h2 class="font-semibold text-emerald-900">Approve</h2><p class="mt-2 text-sm text-emerald-800">This gives the provider a verified badge.</p><button class="btn-primary mt-4">Approve request</button></form>
                <form method="POST" action="{{ route('admin.verifications.reject', $verificationRequest) }}" class="rounded-xl border border-rose-200 bg-rose-50 p-6">@csrf<h2 class="font-semibold text-rose-900">Reject</h2><label class="label mt-3" for="rejection_reason">Reason</label><textarea class="input" id="rejection_reason" name="rejection_reason" minlength="10" maxlength="500" required>{{ old('rejection_reason') }}</textarea>@error('rejection_reason')<p class="field-error">{{ $message }}</p>@enderror<button class="btn-danger mt-4">Reject request</button></form>
            </div>
        @else
            <section class="rounded-xl border bg-white p-6"><p><span class="font-medium capitalize">{{ $verificationRequest->status }}</span> by {{ $verificationRequest->reviewer?->name ?? 'Unknown' }} on {{ $verificationRequest->reviewed_at?->format('d M Y, h:i A') }}.</p>@if($verificationRequest->rejection_reason)<p class="mt-2 text-rose-700">{{ $verificationRequest->rejection_reason }}</p>@endif</section>
        @endif
    </div>
@endsection
