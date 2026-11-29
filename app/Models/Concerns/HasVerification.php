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
