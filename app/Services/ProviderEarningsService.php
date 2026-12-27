<?php

namespace App\Services;

use App\Enums\PaymentStatus;
use App\Models\Payment;
use App\Models\ProviderProfile;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class ProviderEarningsService
{
    /**
     * Record the provider's share of a payment. A new pending payment adds to
     * pending_balance. A settled payment moves that amount to available_balance.
     * Failed/cancelled pending payments remove the reserved pending earning.
     * The F16 marker makes repeated calls safe.
     */
    public function syncPayment(ProviderProfile $profile, Payment $payment): void
    {
        DB::transaction(function () use ($profile, $payment) {
            $lockedPayment = Payment::query()
                ->whereKey($payment->id)
                ->lockForUpdate()
                ->firstOrFail();

            $lockedProfile = ProviderProfile::query()
                ->whereKey($profile->id)
                ->lockForUpdate()
                ->firstOrFail();

            // The existing F8 Payment model stores amount and commission.
            // providerShare() returns amount minus commission.
            $amount = round((float) $lockedPayment->providerShare(), 2);
            if ($amount <= 0) {
                throw new RuntimeException('The provider share must be greater than zero before recording earnings.');
            }

            $state = $lockedPayment->f16_earning_state;
            $status = $lockedPayment->status;

            if ($state === null) {
                if ($status === PaymentStatus::Pending) {
                    $lockedProfile->pending_balance = round((float) $lockedProfile->pending_balance + $amount, 2);
                    $lockedPayment->f16_earning_state = 'pending';
                    $lockedPayment->f16_earning_credited_at = now();
                } elseif ($status === PaymentStatus::Paid && $lockedPayment->settled_at !== null) {
                    // Also supports a payment first seen by F16 after it was settled.
                    $lockedProfile->available_balance = round((float) $lockedProfile->available_balance + $amount, 2);
                    $lockedPayment->f16_earning_state = 'available';
                    $lockedPayment->f16_earning_credited_at = now();
                } else {
                    // Failed/cancelled payments that were never credited do nothing.
                    return;
                }
            } elseif ($state === 'pending' && $status === PaymentStatus::Paid && $lockedPayment->settled_at !== null) {
                $pending = (float) $lockedProfile->pending_balance;
                if ($pending < $amount) {
                    throw new RuntimeException('Pending balance is lower than the earning being released.');
                }

                $lockedProfile->pending_balance = round($pending - $amount, 2);
                $lockedProfile->available_balance = round((float) $lockedProfile->available_balance + $amount, 2);
                $lockedPayment->f16_earning_state = 'available';
            } elseif ($state === 'pending' && in_array($status, [PaymentStatus::Failed, PaymentStatus::Cancelled], true)) {
                $pending = (float) $lockedProfile->pending_balance;
                if ($pending < $amount) {
                    throw new RuntimeException('Pending balance is lower than the earning being reversed.');
                }

                $lockedProfile->pending_balance = round($pending - $amount, 2);
                $lockedPayment->f16_earning_state = 'reversed';
            } else {
                // Already credited/reversed; repeated callbacks cannot add it twice.
                return;
            }

            $lockedProfile->save();
            $lockedPayment->save();
        });
    }
}
