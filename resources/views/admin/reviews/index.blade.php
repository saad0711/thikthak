@extends('layouts.app')

@section('title', 'Review moderation')

{{-- F10: reported reviews for an admin to keep or hide, and hidden ones to restore. --}}
@section('content')
    <div class="flex flex-wrap items-end justify-between gap-4">
        <div>
            <h1 class="page-title">Reviews</h1>
            <p class="mt-1 text-sm text-stone-600">Hidden reviews don't show on the provider's page and don't count towards their rating.</p>
        </div>
        <a href="{{ route('admin.moderation.index') }}" class="btn-secondary">Moderation log</a>
    </div>

    <nav class="mt-6 flex flex-wrap gap-2 text-sm" aria-label="Which reviews">
        @foreach (['reported' => 'Reported ('.$reportedCount.')', 'hidden' => 'Hidden', 'all' => 'All'] as $key => $label)
            <a href="{{ route('admin.reviews.index', ['tab' => $key]) }}"
               @class(['rounded-lg px-3 py-1.5', 'bg-teal-700 text-white' => $tab === $key, 'border border-stone-300 bg-white text-stone-700 hover:bg-stone-100' => $tab !== $key])
               @if ($tab === $key) aria-current="page" @endif>{{ $label }}</a>
        @endforeach
    </nav>

    <div class="mt-6 space-y-4">
        @forelse ($reviews as $review)
            @php($bag = $errors->getBag('review'.$review->id))
            <article class="card space-y-3 text-sm">
                <div class="flex flex-wrap items-start justify-between gap-2">
                    <p>
                        <span class="font-semibold">{{ $review->customer->name }}</span> on
                        <a href="{{ route('providers.show', $review->provider_profile_id) }}#reviews" class="link">{{ $review->providerProfile->user->name }}</a>
                        <span class="text-stone-500">· {{ number_format($review->overallScore(), 1) }}/5 · {{ $review->created_at->format('j M Y') }}</span>
                    </p>
                    <span @class(['rounded-full px-2.5 py-0.5 text-xs font-medium', 'bg-stone-200 text-stone-700' => $review->isHidden(), 'bg-emerald-100 text-emerald-800' => ! $review->isHidden()])>{{ $review->isHidden() ? 'Hidden' : 'Visible' }}</span>
                </div>

                <p class="whitespace-pre-line text-stone-700">{{ $review->comment ?: 'No comment.' }}</p>
                @include('reviews._photos')

                @if ($review->openReports->isNotEmpty())
                    <div class="rounded-lg bg-amber-50 p-3 text-amber-900">
                        <p class="font-medium">Reported by {{ $review->openReports->count() }} {{ Str::plural('person', $review->openReports->count()) }}</p>
                        <ul class="mt-1 space-y-1">
                            @foreach ($review->openReports as $report)
                                <li>{{ $report->user->name }}, {{ $report->created_at->format('j M Y') }}: "{{ $report->reason }}"</li>
                            @endforeach
                        </ul>
                    </div>
                @endif

                <form method="POST" action="{{ route('admin.reviews.moderate', $review) }}" class="space-y-3 border-t border-stone-100 pt-3">
                    @csrf
                    <div>
                        <label for="reason_{{ $review->id }}" class="label">Reason</label>
                        <input id="reason_{{ $review->id }}" name="reason" class="input" minlength="5" maxlength="500" required value="{{ $bag->any() ? old('reason') : '' }}">
                        @if ($bag->any())
                            <p class="field-error">{{ $bag->first() }}</p>
                        @endif
                    </div>
                    <div class="flex flex-wrap gap-3">
                        @if ($review->isHidden())
                            <button type="submit" name="action" value="restore_review" class="btn-primary">Show again</button>
                        @else
                            <button type="submit" name="action" value="hide_review" class="btn-danger">Hide review</button>
                            @if ($review->openReports->isNotEmpty())
                                <button type="submit" name="action" value="keep_review" class="btn-secondary">Keep review</button>
                            @endif
                        @endif
                    </div>
                </form>
            </article>
        @empty
            <div class="card text-center text-sm text-stone-600">
                {{ ['reported' => 'No reported reviews to look at.', 'hidden' => 'No hidden reviews.', 'all' => 'No reviews yet.'][$tab] }}
            </div>
        @endforelse
    </div>

    <div class="mt-6">{{ $reviews->links() }}</div>
@endsection
