<?php

namespace App\Models\Concerns;

use App\Models\PayoutRequest;
use App\Services\PayoutRequestService;
use Illuminate\Database\Eloquent\Relations\HasMany;

trait HasF16Earnings
{
    public function payoutRequests(): HasMany
    {
        return $this->hasMany(PayoutRequest::class, 'provider_profile_id');
    }

    // Class-diagram operation: requestPayout(amount): PayoutRequest.
    public function requestPayout(float $amount, string $bkashNumber): PayoutRequest
    {
        return app(PayoutRequestService::class)->submit($this, $amount, $bkashNumber);
    }
}
