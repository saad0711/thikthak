<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * F18: Smart Matching & Dispatch Engine weights and scoring breakdown.
 *
 * Class diagram: MatchingWeights::score(provider, request) and
 * MatchingWeights::breakdown(provider, request).
 */
class MatchingWeights extends Model
{
    protected $table = 'matching_weights';

    protected $fillable = [
        'distance_weight',
        'rating_weight',
        'acceptance_weight',
        'response_weight',
        'reliability_weight',
        'workload_weight',
        'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'distance_weight' => 'float',
            'rating_weight' => 'float',
            'acceptance_weight' => 'float',
            'response_weight' => 'float',
            'reliability_weight' => 'float',
            'workload_weight' => 'float',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function updatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    /** @return HasMany<DispatchOffer, $this> */
    public function dispatchOffers(): HasMany
    {
        return $this->hasMany(DispatchOffer::class);
    }

    /**
     * @return array<string, float>
     */
    public static function defaults(): array
    {
        return config('thikthak.matching.default_weights', [
            'distance_weight' => 0.30,
            'rating_weight' => 0.20,
            'acceptance_weight' => 0.15,
            'response_weight' => 0.15,
            'reliability_weight' => 0.10,
            'workload_weight' => 0.10,
        ]);
    }

    /**
     * Active weight configuration (latest row, or defaults created on first access).
     */
    public static function current(): self
    {
        return self::query()->latest('id')->first()
            ?? self::create(self::defaults());
    }

    /**
     * Raw configured weights mapped by factor key.
     *
     * @return array<string, float>
     */
    public function rawWeights(): array
    {
        return [
            'distance' => (float) $this->distance_weight,
            'rating' => (float) $this->rating_weight,
            'acceptance' => (float) $this->acceptance_weight,
            'response' => (float) $this->response_weight,
            'reliability' => (float) $this->reliability_weight,
            'workload' => (float) $this->workload_weight,
        ];
    }

    /**
     * Normalized weights summing to 1.0 so admins can adjust any scale freely.
     *
     * @return array<string, float>
     */
    public function normalizedWeights(): array
    {
        $raw = $this->rawWeights();
        $sum = array_sum($raw);

        if ($sum <= 0.0) {
            return [
                'distance' => 1.0 / 6,
                'rating' => 1.0 / 6,
                'acceptance' => 1.0 / 6,
                'response' => 1.0 / 6,
                'reliability' => 1.0 / 6,
                'workload' => 1.0 / 6,
            ];
        }

        return array_map(fn (float $w) => $w / $sum, $raw);
    }

    /**
     * Weighted match score (0.0000 – 1.0000) for a provider against a service request.
     */
    public function score(ProviderProfile $provider, ServiceRequest $request, ?float $maxRadiusKm = null): float
    {
        return $this->scoreAt(
            $provider,
            (float) $request->latitude,
            (float) $request->longitude,
            $maxRadiusKm,
        );
    }

    /**
     * Compute match score for coordinates (used by F6 before/during request dispatch).
     */
    public function scoreAt(ProviderProfile $provider, float $latitude, float $longitude, ?float $maxRadiusKm = null): float
    {
        return $this->breakdownAt($provider, $latitude, $longitude, $maxRadiusKm)['total_score'];
    }

    /**
     * Human-readable score breakdown string (Class diagram: breakdown(provider, request): String).
     */
    public function breakdown(ProviderProfile $provider, ServiceRequest $request, ?float $maxRadiusKm = null): string
    {
        return $this->formatBreakdown($this->factorBreakdown($provider, $request, $maxRadiusKm));
    }

    /**
     * @return array{total_score: float, percentage: float, distance_km: float, factors: array<string, array<string, mixed>>}
     */
    public function factorBreakdown(ProviderProfile $provider, ServiceRequest $request, ?float $maxRadiusKm = null): array
    {
        return $this->breakdownAt(
            $provider,
            (float) $request->latitude,
            (float) $request->longitude,
            $maxRadiusKm,
        );
    }

    /**
     * @return array{total_score: float, percentage: float, distance_km: float, factors: array<string, array<string, mixed>>}
     */
    public function breakdownAt(ProviderProfile $provider, float $latitude, float $longitude, ?float $maxRadiusKm = null): array
    {
        $weights = $this->normalizedWeights();
        $radiusCap = $maxRadiusKm ?? max((float) ($provider->radius_km ?? 15), (float) max(config('thikthak.instant.radius_steps_km', [15])));
        $radiusCap = max(1.0, $radiusCap);

        $distanceKm = round((float) ($provider->distanceTo($latitude, $longitude) ?? $radiusCap), 2);
        $distanceFactor = $this->clamp(1.0 - ($distanceKm / $radiusCap));

        $rating = $provider->averageRating();
        $ratingFactor = $rating !== null ? $this->clamp($rating / 5.0) : 0.60;
        $ratingLabel = $rating !== null ? number_format($rating, 1).' / 5' : 'No ratings yet (neutral)';

        $acceptanceRate = $provider->acceptanceRate();
        $acceptanceFactor = $this->clamp($acceptanceRate / 100.0);

        $responseSeconds = $provider->averageResponseSeconds();
        $maxResponseSeconds = max(60, (int) config('thikthak.matching.max_response_seconds', 3600));
        if ($responseSeconds === null) {
            $responseFactor = 0.70;
            $responseLabel = 'No history yet (neutral)';
        } elseif ($responseSeconds <= 60) {
            $responseFactor = 1.0;
            $responseLabel = '≤ 1 min';
        } else {
            $responseFactor = $this->clamp(1.0 - ($responseSeconds / $maxResponseSeconds));
            $responseLabel = $provider->averageResponseTimeLabel() ?? "{$responseSeconds}s";
        }

        $reliability = $provider->reliabilityScore();
        $reliabilityFactor = $this->clamp($reliability / 100.0);

        $workload = $provider->currentWorkload();
        $maxWorkload = max(1, (int) config('thikthak.matching.max_workload', 5));
        $workloadFactor = $this->clamp(1.0 - ($workload / $maxWorkload));

        $factors = [
            'distance' => $this->buildFactor('Distance', "{$distanceKm} km", $distanceFactor, $weights['distance']),
            'rating' => $this->buildFactor('Rating', $ratingLabel, $ratingFactor, $weights['rating']),
            'acceptance' => $this->buildFactor('Acceptance rate', "{$acceptanceRate}%", $acceptanceFactor, $weights['acceptance']),
            'response' => $this->buildFactor('Response time', $responseLabel, $responseFactor, $weights['response']),
            'reliability' => $this->buildFactor('Reliability', "{$reliability}%", $reliabilityFactor, $weights['reliability']),
            'workload' => $this->buildFactor('Current workload', "{$workload} active", $workloadFactor, $weights['workload']),
        ];

        $totalScore = round(array_sum(array_column($factors, 'contribution')), 4);

        return [
            'total_score' => $totalScore,
            'percentage' => round($totalScore * 100, 1),
            'distance_km' => $distanceKm,
            'factors' => $factors,
        ];
    }

    /**
     * @param  array{total_score: float, percentage: float, distance_km: float, factors: array<string, array<string, mixed>>}  $breakdown
     */
    public function formatBreakdown(array $breakdown): string
    {
        $parts = ["Total: {$breakdown['total_score']} ({$breakdown['percentage']}%)"];

        foreach ($breakdown['factors'] as $factor) {
            $parts[] = sprintf(
                '%s: %s [%.2f × %d%% = %.4f]',
                $factor['label'],
                $factor['raw_label'],
                $factor['factor'],
                round($factor['weight'] * 100),
                $factor['contribution'],
            );
        }

        return implode(' | ', $parts);
    }

    /**
     * @return array{label: string, raw_label: string, factor: float, weight: float, weight_percent: float, contribution: float}
     */
    private function buildFactor(string $label, string $rawLabel, float $factor, float $weight): array
    {
        $factorRounded = round($factor, 4);
        $contribution = round($factorRounded * $weight, 4);

        return [
            'label' => $label,
            'raw_label' => $rawLabel,
            'factor' => $factorRounded,
            'weight' => round($weight, 4),
            'weight_percent' => round($weight * 100, 1),
            'contribution' => $contribution,
        ];
    }

    private function clamp(float $value): float
    {
        return max(0.0, min(1.0, $value));
    }
}
