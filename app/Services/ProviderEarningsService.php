<?php

namespace App\Services;

use App\Enums\EarningState;
use App\Enums\PaymentStatus;
use App\Enums\PayoutStatus;
use App\Models\Payment;
use App\Models\ProviderProfile;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * F16: a provider's balances and monthly earnings, worked out from their
 * payments (F8), refunds, open disputes (F19) and payouts.
 */
class ProviderEarningsService
{
    /**
     * pending:   online money still in the hold period
     * frozen:    online money held by an open dispute
     * available: what can be withdrawn now (below zero if the provider owes ThikThak)
     * withdrawn: payouts requested, approved or paid
     *
     * @return array{pending: float, frozen: float, available: float, withdrawn: float}
     */
    public function balances(ProviderProfile $profile): array
    {
        $payments = $this->payments($profile);
        $inState = fn (EarningState ...$states) => (float) $payments
            ->filter(fn (Payment $payment) => in_array($payment->earningState(), $states, true))
            ->sum(fn (Payment $payment) => $payment->balanceChange());

        $withdrawn = (float) $profile->payoutRequests()
            ->whereIn('status', [PayoutStatus::Pending->value, PayoutStatus::Approved->value, PayoutStatus::Paid->value])
            ->sum('amount');

        return [
            'pending' => round($inState(EarningState::Pending), 2),
            'frozen' => round($inState(EarningState::Frozen), 2),
            'available' => round($inState(EarningState::Available, EarningState::Cash, EarningState::Refunded) - $withdrawn, 2),
            'withdrawn' => round($withdrawn, 2),
        ];
    }

    /**
     * What the provider earned after commission and refunds, month by month,
     * for the chart. Months without earnings are included.
     *
     * @return array<int, array{label: string, value: float}>
     */
    public function monthly(ProviderProfile $profile, int $months = 6): array
    {
        $first = CarbonImmutable::now()->startOfMonth()->subMonths($months - 1);
        $byMonth = $this->payments($profile)
            ->groupBy(fn (Payment $payment) => $payment->settled_at->format('Y-m'))
            ->map(fn (Collection $group) => (float) $group->sum(fn (Payment $payment) => $payment->providerShare()));

        return collect(range(0, $months - 1))
            ->map(fn (int $offset) => $first->addMonths($offset))
            ->map(fn (CarbonImmutable $month) => [
                'label' => $month->format('M Y'),
                'value' => round((float) ($byMonth[$month->format('Y-m')] ?? 0), 2),
            ])
            ->all();
    }

    /**
     * @return Collection<int, Payment>
     */
    private function payments(ProviderProfile $profile): Collection
    {
        return $profile->payments()
            ->whereIn('status', [PaymentStatus::Paid->value, PaymentStatus::Refunded->value])
            ->with(['refunds', 'booking.disputes'])
            ->get();
    }
}
