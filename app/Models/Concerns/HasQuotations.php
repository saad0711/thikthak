<?php

namespace App\Models\Concerns;

use App\Models\Booking;
use App\Models\Quotation;
use App\Models\ServiceRequest;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * F5 relationships and verification/quotation helpers on the shared ProviderProfile.
 */
trait HasQuotations
{
    /** @return HasMany<Quotation, $this> */
    public function quotations(): HasMany
    {
        return $this->hasMany(Quotation::class, 'provider_profile_id');
    }

    /** @return HasMany<Booking, $this> */
    public function bookings(): HasMany
    {
        return $this->hasMany(Booking::class, 'provider_profile_id');
    }

    /**
     * Verified check compatible with F17's verified_at column.
     */
    public function isVerified(): bool
    {
        return $this->verified_at !== null;
    }

    #[Scope]
    protected function verified(Builder $query): void
    {
        $query->whereNotNull('verified_at');
    }

    public function hasActiveQuoteFor(ServiceRequest $serviceRequest): bool
    {
        return $this->quotations()
            ->active()
            ->where('service_request_id', $serviceRequest->id)
            ->exists();
    }

    public function activeQuoteFor(ServiceRequest $serviceRequest): ?Quotation
    {
        return $this->quotations()
            ->active()
            ->where('service_request_id', $serviceRequest->id)
            ->first();
    }
}
