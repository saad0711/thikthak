{{-- F10: a review's photos, each opening full size. Needs $review. --}}
@if ($review->photos->isNotEmpty())
    <div class="mt-3 flex flex-wrap gap-2">
        @foreach ($review->photos as $photo)
            <a href="{{ $photo->url() }}" target="_blank" rel="noopener">
                <img src="{{ $photo->url() }}" alt="Photo {{ $loop->iteration }} from {{ $review->customer->name }}'s review" loading="lazy" class="size-20 rounded-lg object-cover">
            </a>
        @endforeach
    </div>
@endif
