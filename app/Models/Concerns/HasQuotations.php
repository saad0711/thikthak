<?php

namespace App\Models\Concerns;

use App\Models\Booking;
use App\Models\Quotation;
use App\Models\ServiceRequest;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * F5 relationships and quotation helpers on the shared ProviderProfile.
 * The verified check (isVerified, verified scope) comes from F17's HasVerification.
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
