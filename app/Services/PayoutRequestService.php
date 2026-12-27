<?php

namespace App\Services;

use App\Models\PayoutRequest;
use App\Models\ProviderProfile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PayoutRequestService
{
    public function submit(ProviderProfile $profile, float $amount, string $bkashNumber): PayoutRequest
    {
        if ($amount <= 0) {
            throw ValidationException::withMessages(['amount' => 'Enter an amount greater than zero.']);
        }

        if (! preg_match('/^01[3-9][0-9]{8}$/', $bkashNumber)) {
            throw ValidationException::withMessages(['bkash_number' => 'Enter a valid Bangladeshi bKash number.']);
        }

        return DB::transaction(function () use ($profile, $amount, $bkashNumber) {
            $lockedProfile = ProviderProfile::query()
                ->whereKey($profile->id)
                ->lockForUpdate()
                ->firstOrFail();

            $available = (float) $lockedProfile->available_balance;
            $amount = round($amount, 2);

            if ($amount > $available) {
                throw ValidationException::withMessages([
                    'amount' => 'The requested amount is greater than your available balance.',
                ]);
            }

            // Reserve the money immediately so the provider cannot request it twice.
            $lockedProfile->available_balance = round($available - $amount, 2);
            $lockedProfile->save();

            $request = $lockedProfile->payoutRequests()->create([
                'amount' => $amount,
                'bkash_number' => $bkashNumber,
                'status' => PayoutRequest::STATUS_DRAFT,
            ]);
            $request->submit();

            return $request->fresh();
        });
    }
}
