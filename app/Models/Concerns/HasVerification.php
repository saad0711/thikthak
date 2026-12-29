<?php

namespace App\Models\Concerns;

use App\Models\VerificationRequest;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * F17 Provider Verification (KYC), added to the shared ProviderProfile model.
 *
 * Unverified providers can't quote (F5) or appear in discovery (F2); both use
 * isVerified() and the verified() scope from here.
 */
trait HasVerification
{
    public function verificationRequests(): HasMany
    {
        return $this->hasMany(VerificationRequest::class);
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
