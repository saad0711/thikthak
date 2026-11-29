<?php

namespace App\Models\Concerns;

use App\Models\VerificationRequest;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;
use App\Models\Review;

trait HasVerification
{
    public function verificationRequests(): HasMany
    {
        return $this->hasMany(VerificationRequest::class);
    }

    public function reviews(): HasMany { return $this->hasMany(Review::class); }

    public function completedJobsCount(): int
    {
        return $this->bookings()->where('status', 'completed')->count();
    }

    public function averageRating(): ?float
    {
        $average = $this->reviews()->where('moderation_status', 'visible')
            ->selectRaw('(quality_score + punctuality_score + value_score) / 3.0 as score')
            ->average('score');

        return $average === null ? null : round((float) $average, 2);
    }

    public function bookings(): HasMany { return $this->hasMany(\App\Models\Booking::class); }

    public function averageResponseSeconds(): ?int
    {
        $responses = $this->relationLoaded('serviceRequestResponses')
            ? $this->serviceRequestResponses
            : $this->serviceRequestResponses()->whereNotNull('first_responded_at')->get();

        $seconds = $responses->map(fn (\App\Models\ServiceRequestProviderResponse $response) => $response->responseSeconds())
            ->filter(fn (?int $value) => $value !== null);

        return $seconds->isEmpty() ? null : (int) round($seconds->avg());
    }

    public function averageResponseTimeLabel(): ?string
    {
        $seconds = $this->averageResponseSeconds();
        if ($seconds === null) return null;
        if ($seconds < 3600) return max(1, (int) round($seconds / 60)).' min';

        return number_format($seconds / 3600, 1).' hr';
    }

    public function isVerified(): bool
    {
        return $this->verified_at !== null;
    }

    public function hasPendingVerification(): bool
    {
        return $this->verificationRequests()->where('status', VerificationRequest::PENDING)->exists();
    }

    public function scopeVerified(Builder $query): void
    {
        $query->whereNotNull('verified_at');
    }
}
