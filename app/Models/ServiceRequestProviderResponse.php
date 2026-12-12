<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * F3: a provider's first response to a job, used for "average response time".
 *
 * A job becomes available when a customer posts it for quotes (F5) or when an
 * instant-job offer reaches the provider (F6). The provider responds by sending
 * a quotation, or by accepting or declining the offer. Both times are set by the
 * server, and the unique key keeps only the first response for each job.
 */
class ServiceRequestProviderResponse extends Model
{
    protected $fillable = ['service_request_id', 'provider_profile_id', 'made_available_at', 'first_responded_at'];

    protected function casts(): array
    {
        return [
            'made_available_at' => 'datetime',
            'first_responded_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<ServiceRequest, $this> */
    public function serviceRequest(): BelongsTo
    {
        return $this->belongsTo(ServiceRequest::class);
    }

    /** @return BelongsTo<ProviderProfile, $this> */
    public function providerProfile(): BelongsTo
    {
        return $this->belongsTo(ProviderProfile::class);
    }

    /**
     * Record that the provider responded now. Later responses to the same job
     * (a revised quote, say) don't change the first one.
     */
    public static function record(int $serviceRequestId, int $providerProfileId, CarbonInterface $madeAvailableAt): self
    {
        $response = self::query()->firstOrCreate(
            ['service_request_id' => $serviceRequestId, 'provider_profile_id' => $providerProfileId],
            ['made_available_at' => $madeAvailableAt],
        );

        $response->recordFirstResponse();

        return $response;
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

        return (int) $this->made_available_at->diffInSeconds($this->first_responded_at);
    }
}
