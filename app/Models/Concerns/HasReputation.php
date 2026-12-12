<?php

namespace App\Models\Concerns;

use App\Enums\BookingStatus;
use App\Models\ServiceRequestProviderResponse;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * F3 Provider Comparison, added to the shared ProviderProfile model: jobs done
 * and response time, worked out from real bookings and responses.
 * F10 Ratings & Reviews adds the reviews and the average rating here.
 */
trait HasReputation
{
    /**
     * The average rating. Reviews arrive with F10 (Sprint 4); until then there are none.
     */
    public function averageRating(): ?float
    {
        return null;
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
