<?php

namespace App\Services;

use App\Exceptions\PayoutNotAllowed;
use App\Models\PayoutRequest;
use App\Models\ProviderProfile;
use Illuminate\Support\Facades\DB;

class PayoutRequestService
{
    /**
     * Business rules (F16): at least the minimum, and no more than the available
     * balance. The provider is locked, so two requests sent at the same moment
     * can't both use the same money.
     */
    public function submit(ProviderProfile $profile, float $amount, string $bkashNumber): PayoutRequest
    {
        return DB::transaction(function () use ($profile, $amount, $bkashNumber) {
            $locked = ProviderProfile::query()->whereKey($profile->getKey())->lockForUpdate()->firstOrFail();
            $amount = round($amount, 2);

            if ($amount < (float) config('thikthak.payouts.minimum')) {
                throw PayoutNotAllowed::belowMinimum();
            }

            $available = $locked->availableBalance();
            if ($amount > $available) {
                throw PayoutNotAllowed::notEnough($available);
            }

            $payout = $locked->payoutRequests()->make(['amount' => $amount, 'bkash_number' => $bkashNumber]);
            $payout->submit();

            return $payout;
        });
    }
}
