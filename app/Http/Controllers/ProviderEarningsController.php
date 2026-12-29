<?php

namespace App\Http\Controllers;

use App\Enums\PaymentStatus;
use App\Exceptions\PayoutNotAllowed;
use App\Http\Requests\StorePayoutRequest;
use App\Services\ProviderEarningsService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * F16, provider side: balances, the monthly chart, earnings history and payouts.
 */
class ProviderEarningsController extends Controller
{
    public function index(Request $request, ProviderEarningsService $earnings): View
    {
        $profile = $request->user()->providerProfile;

        return view('provider.earnings.index', [
            'balances' => $earnings->balances($profile),
            'monthly' => $earnings->monthly($profile),
            'history' => $profile->payments()
                ->whereIn('status', [PaymentStatus::Paid->value, PaymentStatus::Refunded->value])
                ->with(['refunds', 'booking.disputes', 'booking.serviceRequest.service'])
                ->latest('settled_at')
                ->paginate(10, pageName: 'history')
                ->withQueryString(),
            'payouts' => $profile->payoutRequests()->latest('id')->paginate(10, pageName: 'payouts')->withQueryString(),
        ]);
    }

    public function store(StorePayoutRequest $request): RedirectResponse
    {
        try {
            $payout = $request->user()->providerProfile->requestPayout(
                (float) $request->validated('amount'),
                $request->validated('bkash_number'),
            );
        } catch (PayoutNotAllowed $e) {
            return back()->withInput()->withErrors(['amount' => $e->getMessage()]);
        }

        return redirect()->route('provider.earnings.index')
            ->with('status', "Your {$payout->amountLabel()} payout request was sent. An admin will review it.");
    }
}
