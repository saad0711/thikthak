@extends('layouts.app')

@section('title', 'Provider verification')

@section('content')
    @php($maxMb = config('thikthak.verification.max_file_kb') / 1024)
    <div class="mx-auto max-w-3xl space-y-6">
        <div>
            <h1 class="text-2xl font-bold">Provider verification</h1>
            <p class="mt-1 text-sm text-stone-600">Submit your NID documents securely for an administrator to review.</p>
        </div>

        @if ($profile->isVerified())
            <div class="rounded-lg border border-emerald-200 bg-emerald-50 p-4 text-emerald-800">Your account is verified. <x-verified-badge :profile="$profile" /></div>
        @elseif ($profile->hasPendingVerification())
            <div class="rounded-lg border border-amber-200 bg-amber-50 p-4 text-amber-800">Your verification request is pending review.</div>
        @else
            <form method="POST" action="{{ route('provider.verification.store') }}" enctype="multipart/form-data" class="space-y-5 rounded-xl border bg-white p-6 shadow-sm">
                @csrf
                @error('verification') <p class="field-error">{{ $message }}</p> @enderror
                <x-input label="NID number" name="nid_number" inputmode="numeric" maxlength="17" hint="Use a 10, 13, or 17 digit NID number." required />
                <x-input label="NID front image" name="nid_front" type="file" accept=".jpg,.jpeg,.png,.webp" :hint="'JPG, PNG, or WEBP; maximum '.$maxMb.' MB.'" required />
                <x-input label="NID back image" name="nid_back" type="file" accept=".jpg,.jpeg,.png,.webp" :hint="'JPG, PNG, or WEBP; maximum '.$maxMb.' MB.'" required />
                <x-input label="Extra document (optional)" name="extra_document" type="file" accept=".jpg,.jpeg,.png,.webp,.pdf" :hint="'Certificate or trade licence; maximum '.$maxMb.' MB.'" />
                <button class="btn-primary">Submit for verification</button>
            </form>
        @endif

        @if ($requests->isNotEmpty())
            <section class="rounded-xl border bg-white p-6 shadow-sm">
                <h2 class="text-lg font-semibold">Verification history</h2>
                <div class="mt-4 space-y-3">
                    @foreach ($requests as $item)
                        <div class="rounded-lg border p-3 text-sm">
                            <span class="font-medium capitalize">{{ $item->status }}</span> - submitted {{ $item->created_at->format('d M Y') }}
                            @if ($item->status === 'rejected') <p class="mt-1 text-rose-700">Reason: {{ $item->rejection_reason }}</p> @endif
                        </div>
                    @endforeach
                </div>
            </section>
        @endif
    </div>
@endsection
