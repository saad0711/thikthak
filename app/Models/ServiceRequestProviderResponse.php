<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * The first genuine provider response to a service request.
 * Availability and response timestamps are server generated; customers never
 * write this record and a unique key permits only one first response.
 */
class ServiceRequestProviderResponse extends Model
{
    protected $fillable = ['service_request_id', 'provider_profile_id', 'made_available_at', 'first_responded_at'];

    protected function casts(): array
    {
        return ['made_available_at' => 'datetime', 'first_responded_at' => 'datetime'];
    }

    public function serviceRequest(): BelongsTo
    {
        return $this->belongsTo(ServiceRequest::class);
    }

    public function providerProfile(): BelongsTo
    {
        return $this->belongsTo(ProviderProfile::class);
    }

    public function recordFirstResponse(): bool
    {
        if ($this->first_responded_at !== null) {
            return false;
        }

        return $this->update(['first_responded_at' => now()]);
    }

    public function responseSeconds(): ?int
    {
        if ($this->first_responded_at === null || $this->first_responded_at->lt($this->made_available_at)) {
            return null;
        }

        return $this->made_available_at->diffInSeconds($this->first_responded_at);
    }
}
