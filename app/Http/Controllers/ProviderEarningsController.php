<?php

namespace App\Http\Controllers;

use App\Http\Requests\StorePayoutRequest;
use App\Models\ProviderProfile;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class ProviderEarningsController extends Controller
{
    public function index(): View
    {
        $profile = ProviderProfile::query()
            ->where('user_id', auth()->id())
            ->firstOrFail();

        $payoutRequests = $profile->payoutRequests()->latest('requested_at')->paginate(10);
        $chart = [
            'pending' => (float) $profile->pending_balance,
            'available' => (float) $profile->available_balance,
        ];

        return view('provider.earnings.index', compact('profile', 'payoutRequests', 'chart'));
    }

    public function store(StorePayoutRequest $request): RedirectResponse
    {
        $profile = ProviderProfile::query()
            ->where('user_id', $request->user()->id)
            ->firstOrFail();

        $profile->requestPayout(
            (float) $request->validated('amount'),
            $request->validated('bkash_number')
        );

        return redirect()->route('provider.earnings.index')
            ->with('status', 'Your payout request has been submitted for admin review.');
    }
}
