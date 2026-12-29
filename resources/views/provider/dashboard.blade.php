@extends('layouts.app')

@section('title', 'Provider dashboard')

@section('content')
    <h1 class="page-title">Hello, {{ $user->name }}</h1>
    <p class="mt-1 text-sm text-stone-600">Provider since {{ $user->created_at->format('F Y') }}.</p>

    {{-- F7: bookings customers made in your free slots. --}}
    <div class="card mt-6 flex flex-wrap items-center justify-between gap-4">
        <div>
            <h2 class="font-semibold">Bookings</h2>
            <p class="mt-1 text-sm text-stone-600">
                {{ $upcomingBookings }} upcoming {{ Str::plural('booking', $upcomingBookings) }}
                @if ($nextBooking)
                    · next: {{ $nextBooking->scheduled_start->format('D, j M \a\t g:i a') }}
                @endif
                · reliability {{ rtrim(rtrim(number_format($reliability, 1), '0'), '.') }}%
            </p>
        </div>
        <a href="{{ route('provider.bookings.index') }}" class="btn-primary text-xs">See bookings</a>
    </div>

    {{-- F6 and F8: urgent jobs waiting for you, and what you've earned. --}}
    <div class="mt-4 grid gap-4 md:grid-cols-2">
        <div class="card flex flex-wrap items-center justify-between gap-3">
            <div>
                <h2 class="font-semibold">Instant jobs</h2>
                <p class="mt-1 text-sm text-stone-600">
                    @if ($profile?->is_online)
                        {{ $liveOffers }} waiting for your answer. The first provider to accept gets the job.
                    @else
                        You're offline. Go online to receive urgent jobs nearby.
                    @endif
                </p>
            </div>
            <a href="{{ route('provider.instant.index') }}" class="btn-secondary text-xs">Open</a>
        </div>
        <div class="card flex flex-wrap items-center justify-between gap-3">
            <div>
                <h2 class="font-semibold">Earnings</h2>
                <p class="mt-1 text-sm text-stone-600">{{ \App\Support\Money::bdt($earned) }} earned after the {{ config('thikthak.payments.commission_percent') }}% platform commission.</p>
            </div>
            <a href="{{ route('provider.earnings.index') }}" class="btn-secondary text-xs">Earnings and payouts</a>
        </div>
    </div>

    <div class="mt-6 grid gap-4 md:grid-cols-3">
        <div class="card">
            <h2 class="font-semibold">Profile &amp; portfolio</h2>
            <p class="mt-1 text-sm text-stone-600">Your services, prices, service area, certifications and past work.</p>
            <div class="mt-4 flex items-center gap-3">
                <a href="{{ route('provider.profile.edit') }}" class="btn-primary text-xs">Edit profile</a>
                @if ($profile)
                    <a href="{{ route('providers.show', $profile) }}" class="link text-xs">View public page</a>
                @endif
            </div>
        </div>
        <div class="card">
            <h2 class="font-semibold">Availability</h2>
            <p class="mt-1 text-sm text-stone-600">Working hours, days off and going online for instant jobs.</p>
            <div class="mt-4 flex items-center gap-3">
                <a href="{{ route('provider.availability.edit') }}" class="btn-primary text-xs">Manage availability</a>
                <a href="{{ route('provider.schedule.week') }}" class="link text-xs">View calendar</a>
            </div>
        </div>
        <div class="card">
            <h2 class="font-semibold">Verification</h2>
            @if ($profile?->isVerified())
                <p class="mt-1 text-sm text-stone-600">You're verified. Customers see the badge on your profile.</p>
                <div class="mt-3"><x-verified-badge :profile="$profile" /></div>
            @elseif ($profile?->hasPendingVerification())
                <p class="mt-1 text-sm text-stone-600">Your NID is waiting for an admin to review it.</p>
                <a href="{{ route('provider.verification.show') }}" class="link mt-3 inline-block text-xs">See status</a>
            @else
                <p class="mt-1 text-sm text-stone-600">Upload your NID to get the verified badge. Until then you can't quote or appear in search.</p>
                <a href="{{ route('provider.verification.show') }}" class="btn-primary mt-3 inline-block text-xs">Get verified</a>
            @endif
        </div>
        <div class="card">
            <h2 class="font-semibold">Job Board &amp; Quotations</h2>
            <p class="mt-1 text-sm text-stone-600">Browse matching customer requests and submit or manage itemized quotes.</p>
            <div class="mt-4 flex items-center gap-3">
                <a href="{{ route('provider.jobs.index') }}" class="btn-primary text-xs">Browse jobs</a>
                <a href="{{ route('provider.quotations.index') }}" class="link text-xs">My quotes</a>
            </div>
        </div>
    </div>

    <div class="card mt-6">
        <h2 class="font-semibold">Meanwhile</h2>
        <p class="mt-1 text-sm text-stone-600">
            Keep your <a href="{{ route('account.edit') }}" class="link">account details</a> up to date and
            <a href="{{ route('catalog.search') }}" class="link">look through the service catalog</a> to see what customers can request.
        </p>
    </div>
@endsection
