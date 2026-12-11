<?php

namespace App\Models\Concerns;

use App\Enums\BookingStatus;
use App\Models\Review;
use App\Models\ServiceRequestProviderResponse;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * F3 Provider Comparison and F10 Ratings & Reviews, added to the shared
 * ProviderProfile model: reviews, average rating, jobs done and response time.
 * Every figure is worked out from real bookings, reviews and responses.
 */
trait HasReputation
{
    /**
     * Every review of this provider, including hidden ones.
     *
     * @return HasMany<Review, $this>
     */
    public function reviews(): HasMany
    {
        return $this->hasMany(Review::class);
    }

    /**
     * Reviews the public can see. Hidden reviews don't count towards the rating.
     *
     * @return HasMany<Review, $this>
     */
    public function visibleReviews(): HasMany
    {
        return $this->reviews()->where('moderation_status', Review::VISIBLE);
    }

    /**
     * Average of the three scores across visible reviews, or null with no reviews.
     * Worked out from the reviews each time, so it is always up to date.
     */
    public function averageRating(): ?float
    {
        $average = $this->visibleReviews()
            ->selectRaw('AVG((quality_score + punctuality_score + value_score) / 3.0) as score')
            ->value('score');

        return $average === null ? null : round((float) $average, 2);
    }

    /**
     * The average of each score separately, for the rating breakdown.
     *
     * @return array{quality: float, punctuality: float, value: float}
     */
    public function ratingBreakdown(): array
    {
        $row = $this->visibleReviews()
            ->selectRaw('AVG(quality_score) as quality, AVG(punctuality_score) as punctuality, AVG(value_score) as value')
            ->first();

        return [
            'quality' => round((float) $row?->quality, 1),
            'punctuality' => round((float) $row?->punctuality, 1),
            'value' => round((float) $row?->value, 1),
        ];
    }

    public function completedJobsCount(): int
    {
        return $this->bookings()->where('status', BookingStatus::Completed->value)->count();
    }

    /**
     * @return HasMany<ServiceRequestProviderResponse, $this>
     */
    public function serviceRequestResponses(): HasMany
    {
        return $this->hasMany(ServiceRequestProviderResponse::class);
    }

    /**
     * Mean time from a job becoming available to this provider's first response.
     */
    public function averageResponseSeconds(): ?int
    {
        $responses = $this->relationLoaded('serviceRequestResponses')
            ? $this->serviceRequestResponses
            : $this->serviceRequestResponses()->whereNotNull('first_responded_at')->get();

        $seconds = $responses
            ->map(fn (ServiceRequestProviderResponse $response) => $response->responseSeconds())
            ->filter(fn (?int $value) => $value !== null);

        return $seconds->isEmpty() ? null : (int) round($seconds->avg());
    }

    public function averageResponseTimeLabel(): ?string
    {
        $seconds = $this->averageResponseSeconds();

        if ($seconds === null) {
            return null;
        }

        if ($seconds < 3600) {
            return max(1, (int) round($seconds / 60)).' min';
        }

        return number_format($seconds / 3600, 1).' hr';
    }
}
