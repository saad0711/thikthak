@extends('layouts.app')

@section('title', $profile->user->name . ' - ThikThak')

@section('content')
<div class="max-w-3xl mx-auto py-8 px-4 space-y-6">

    {{-- Header: photo, name, experience, service area --}}
    <div class="bg-white p-5 rounded shadow flex flex-wrap items-center gap-5">
        @if ($profile->photo_path)
            <img src="{{ $profile->photoUrl() }}" alt="Photo of {{ $profile->user->name }}" class="w-28 h-28 rounded-full object-cover">
        @else
            <div class="w-28 h-28 rounded-full bg-gray-200 flex items-center justify-center text-3xl text-gray-500">
                {{ mb_substr($profile->user->name, 0, 1) }}
            </div>
        @endif

        <div>
            <h1 class="text-2xl font-bold">{{ $profile->user->name }}</h1>

            @if ($profile->years_experience !== null)
                <p class="text-gray-700">{{ $profile->years_experience }} years of experience</p>
            @endif

            {{-- Only the area name and radius are public. The exact map pin stays private. --}}
            @if ($profile->hasServiceArea())
                <p class="text-gray-700">Works in {{ $profile->area_name }}, within {{ $profile->radius_km }} km</p>
            @endif

            {{-- F17: verified badge. F10: average rating from visible reviews. --}}
            @php($average = $profile->averageRating())
            @php($reviewCount = $visibleReviews->count())
            <div class="mt-2 flex flex-wrap items-center gap-2">
                <x-verified-badge :profile="$profile" />
                <span class="text-sm text-gray-700">
                    {{ $average !== null ? number_format($average, 1).'/5 from '.$reviewCount.' '.str('review')->plural($reviewCount) : 'No reviews yet' }}
                </span>
            </div>
        </div>

        {{-- F7: customers book a free slot from here. --}}
        <div class="ml-auto">
            @auth
                @if (auth()->user()->isCustomer())
                    @if ($profile->acceptsBookings())
                        <a href="{{ route('bookings.create', $profile) }}" class="btn-primary">Book a slot</a>
                    @else
                        <p class="text-sm text-stone-500">Not taking bookings right now.</p>
                    @endif
                @endif
            @else
                <a href="{{ route('login') }}" class="btn-primary">Log in to book</a>
            @endauth
        </div>
    </div>

    {{-- About --}}
    @if ($profile->bio)
        <section class="bg-white p-5 rounded shadow">
            <h2 class="text-lg font-semibold mb-2">About</h2>
            <p class="whitespace-pre-line">{{ $profile->bio }}</p>
        </section>
    @endif

    {{-- Services with the provider's own prices --}}
    <section class="bg-white p-5 rounded shadow">
        <h2 class="text-lg font-semibold mb-2">Services and prices</h2>
        @if ($profile->services->isEmpty())
            <p class="text-gray-600">No services listed yet.</p>
        @else
            <ul class="divide-y">
                @foreach ($profile->services as $service)
                    <li class="py-2 flex justify-between">
                        <span>{{ $service->name }}</span>
                        <span class="font-medium">{{ number_format($service->pivot->price, 2) }} BDT</span>
                    </li>
                @endforeach
            </ul>
        @endif
    </section>

    {{-- F10: ratings and reviews. Only visible reviews are shown and counted. --}}
    <section class="bg-white p-5 rounded shadow" id="reviews">
        <h2 class="text-lg font-semibold mb-2">Ratings and reviews</h2>

        @if ($visibleReviews->isNotEmpty())
            @php($breakdown = $profile->ratingBreakdown())
            <p class="mb-3 text-sm text-gray-600">
                Quality {{ number_format($breakdown['quality'], 1) }} ·
                Punctuality {{ number_format($breakdown['punctuality'], 1) }} ·
                Value {{ number_format($breakdown['value'], 1) }}
            </p>
        @endif

        @php($isOwner = auth()->check() && auth()->user()->providerProfile?->is($profile))

        @forelse ($visibleReviews as $review)
            <article class="border-t py-3 first:border-t-0">
                <p class="font-medium">
                    {{ $review->customer->name }}
                    <span class="text-sm font-normal text-gray-600">{{ number_format($review->overallScore(), 1) }}/5 · {{ $review->created_at->format('j M Y') }}</span>
                </p>
                <p class="text-sm text-gray-600">Quality {{ $review->quality_score }}/5 · Punctuality {{ $review->punctuality_score }}/5 · Value {{ $review->value_score }}/5</p>

                @if ($review->comment)
                    <p class="mt-2 whitespace-pre-line">{{ $review->comment }}</p>
                @endif
                @include('reviews._photos')

                @if ($review->provider_reply)
                    <div class="mt-3 rounded bg-teal-50 p-3 text-sm">
                        <strong>Reply from {{ $profile->user->name }}:</strong> {{ $review->provider_reply }}
                    </div>
                @elseif ($isOwner)
                    {{-- The provider can reply once to each review. --}}
                    <form method="POST" action="{{ route('provider.reviews.reply', $review) }}" class="mt-3 space-y-2">
                        @csrf
                        <x-textarea label="Your reply (you can reply once)" name="provider_reply" rows="2" maxlength="1000" required />
                        <button type="submit" class="btn-secondary">Post reply</button>
                    </form>
                @endif

                {{-- Report the review to the admins, once. --}}
                @if (auth()->user() && $review->canBeReportedBy(auth()->user()))
                    @if ($review->isReportedBy(auth()->user()))
                        <p class="mt-2 text-xs text-gray-500">You reported this review.</p>
                    @else
                        @php($bag = $errors->getBag('review'.$review->id))
                        <details class="mt-2 text-sm" @if ($bag->any()) open @endif>
                            <summary class="cursor-pointer text-xs text-gray-500 hover:text-gray-800">Report review</summary>
                            <form method="POST" action="{{ route('reviews.report', $review) }}" class="mt-2 space-y-2">
                                @csrf
                                <label for="report_{{ $review->id }}" class="label">What is wrong with this review?</label>
                                <textarea id="report_{{ $review->id }}" name="reason" rows="2" minlength="5" maxlength="500" required class="input">{{ $bag->any() ? old('reason') : '' }}</textarea>
                                @if ($bag->any())
                                    <p class="field-error">{{ $bag->first() }}</p>
                                @endif
                                <button type="submit" class="btn-secondary">Send report</button>
                            </form>
                        </details>
                    @endif
                @endif
            </article>
        @empty
            <p class="text-gray-600">No reviews yet.</p>
        @endforelse
    </section>

    {{-- Certifications (title, issuer, year only. The files stay private.) --}}
    <section class="bg-white p-5 rounded shadow">
        <h2 class="text-lg font-semibold mb-2">Certifications</h2>
        @if ($profile->certifications->isEmpty())
            <p class="text-gray-600">No certifications listed yet.</p>
        @else
            <ul class="divide-y">
                @foreach ($profile->certifications as $certification)
                    <li class="py-2">
                        <p class="font-medium">{{ $certification->title }}</p>
                        <p class="text-sm text-gray-600">{{ $certification->issuer }}, {{ $certification->year }}</p>
                    </li>
                @endforeach
            </ul>
        @endif
    </section>

    {{-- Portfolio --}}
    <section class="bg-white p-5 rounded shadow">
        <h2 class="text-lg font-semibold mb-2">Portfolio</h2>
        @if ($profile->portfolioItems->isEmpty())
            <p class="text-gray-600">No portfolio images yet.</p>
        @else
            <div class="grid grid-cols-2 sm:grid-cols-3 gap-4">
                @foreach ($profile->portfolioItems as $item)
                    <div>
                        <img src="{{ $item->imageUrl() }}" alt="{{ $item->caption ?? 'Portfolio image' }}" class="w-full h-32 object-cover rounded">
                        @if ($item->caption)
                            <p class="text-sm mt-1">{{ $item->caption }}</p>
                        @endif
                    </div>
                @endforeach
            </div>
        @endif
    </section>

</div>
@endsection
