<?php

namespace App\Models\Concerns;

use App\Models\PayoutRequest;
use App\Services\PayoutRequestService;
use App\Services\ProviderEarningsService;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * F16 Earnings & Payouts, added to the shared ProviderProfile model.
 *
 * The class diagram marks both balances as derived, so they are worked out from
 * the payments and payouts each time and can never drift from them.
 */
trait HasF16Earnings
{
    /** @return HasMany<PayoutRequest, $this> */
    public function payoutRequests(): HasMany
    {
        return $this->hasMany(PayoutRequest::class);
    }

    /**
     * Still in the hold period, or frozen by a dispute.
     */
    public function pendingBalance(): float
    {
        $balances = app(ProviderEarningsService::class)->balances($this);

        return round($balances['pending'] + $balances['frozen'], 2);
    }

    /**
     * What can be withdrawn now. Below zero if the provider owes ThikThak
     * (commission on cash jobs, or a refund after a payout).
     */
    public function availableBalance(): float
    {
        return app(ProviderEarningsService::class)->balances($this)['available'];
    }

    /**
     * Class diagram: requestPayout(amount).
     */
    public function requestPayout(float $amount, string $bkashNumber): PayoutRequest
    {
        return app(PayoutRequestService::class)->submit($this, $amount, $bkashNumber);
    }
}
