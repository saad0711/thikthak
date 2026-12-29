<?php

namespace App\Services;

use App\Enums\BookingStatus;
use App\Models\MatchingWeights;
use App\Models\ProviderProfile;
use App\Models\ServiceRequest;
use Illuminate\Support\Collection;

/**
 * F18 Smart Matching & Dispatch Engine.
 *
 * Filters eligible providers (verified, online, right service/category, within
 * radius) and ranks them using the admin-configured MatchingWeights across 6
 * signals: distance, rating, acceptance rate, response time, reliability and
 * current workload.
 */
class SmartMatcher
{
    /**
     * Rank eligible providers for an existing ServiceRequest.
     *
     * @param  array<int, int>  $excludeProfileIds
     * @return Collection<int, array{profile: ProviderProfile, distance: float, score: float, breakdown: array<string, mixed>, breakdown_text: string, weights_id: int}>
     */
    public function rankForRequest(
        ServiceRequest $request,
        array $excludeProfileIds = [],
        ?float $maxRadiusKm = null,
        ?MatchingWeights $weights = null,
    ): Collection {
        if ($request->latitude === null || $request->longitude === null) {
            return collect();
        }

        return $this->rankAt(
            (float) $request->latitude,
            (float) $request->longitude,
            (int) $request->service_id,
            $excludeProfileIds,
            $maxRadiusKm,
            $weights,
        );
    }

    /**
     * Suggest top-matched verified, online providers for a quote-mode request (F5).
     * Excludes providers who have already submitted a quotation on this request.
     *
     * @return Collection<int, array{profile: ProviderProfile, distance: float, score: float, breakdown: array<string, mixed>, breakdown_text: string, weights_id: int}>
     */
    public function suggestForRequest(ServiceRequest $request, ?int $limit = null, ?MatchingWeights $weights = null): Collection
    {
        $limit ??= (int) config('thikthak.matching.suggestion_limit', 5);
        $alreadyQuoted = $request->quotations()->pluck('provider_profile_id')->all();

        return $this->rankForRequest($request, $alreadyQuoted, weights: $weights)
            ->take($limit)
            ->values();
    }

    /**
     * Rank eligible verified, online providers around a coordinate pair for a service.
     *
     * @param  array<int, int>  $excludeProfileIds
     * @return Collection<int, array{profile: ProviderProfile, distance: float, score: float, breakdown: array<string, mixed>, breakdown_text: string, weights_id: int}>
     */
    public function rankAt(
        float $latitude,
        float $longitude,
        int $serviceId,
        array $excludeProfileIds = [],
        ?float $maxRadiusKm = null,
        ?MatchingWeights $weights = null,
    ): Collection {
        $weights ??= MatchingWeights::current();

        return ProviderProfile::query()
            ->discoverable()
            ->reaching($latitude, $longitude)
            ->where('is_online', true)
            ->when($excludeProfileIds !== [], fn ($q) => $q->whereNotIn('id', $excludeProfileIds))
            ->whereHas('services', fn ($query) => $query->available()->whereKey($serviceId))
            ->with([
                'user',
                'services' => fn ($query) => $query->whereKey($serviceId),
                'dispatchOffers:id,provider_profile_id,status',
                'serviceRequestResponses',
            ])
            ->withCount([
                'bookings as active_bookings_count' => fn ($query) => $query->whereIn('status', BookingStatus::activeValues()),
            ])
            ->get()
            ->filter(function (ProviderProfile $profile) use ($latitude, $longitude, $maxRadiusKm) {
                if (! $profile->covers($latitude, $longitude)) {
                    return false;
                }

                if ($maxRadiusKm !== null && (float) $profile->distanceTo($latitude, $longitude) > $maxRadiusKm) {
                    return false;
                }

                return true;
            })
            ->map(function (ProviderProfile $profile) use ($weights, $latitude, $longitude, $maxRadiusKm) {
                $breakdown = $weights->breakdownAt($profile, $latitude, $longitude, $maxRadiusKm);

                return [
                    'profile' => $profile,
                    'distance' => $breakdown['distance_km'],
                    'score' => $breakdown['total_score'],
                    'breakdown' => $breakdown,
                    'breakdown_text' => $weights->formatBreakdown($breakdown),
                    'weights_id' => $weights->getKey(),
                ];
            })
            ->sort(function (array $a, array $b) {
                $scoreCmp = $b['score'] <=> $a['score'];

                return $scoreCmp !== 0 ? $scoreCmp : ($a['distance'] <=> $b['distance']);
            })
            ->values();
    }
}
