<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\PayoutRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class PayoutRequestController extends Controller
{
    public function index(): View
    {
        $payoutRequests = PayoutRequest::query()
            ->with('providerProfile.user')
            ->latest('requested_at')
            ->paginate(20);

        return view('admin.payouts.index', compact('payoutRequests'));
    }

    public function approve(PayoutRequest $payoutRequest): RedirectResponse
    {
        $this->authorize('approve', $payoutRequest);
        $payoutRequest->approve();

        return back()->with('status', 'Payout request approved.');
    }

    public function reject(Request $request, PayoutRequest $payoutRequest): RedirectResponse
    {
        $this->authorize('reject', $payoutRequest);
        $validated = $request->validate([
            'reason' => ['required', 'string', 'min:5', 'max:500'],
        ]);
        $payoutRequest->reject($validated['reason']);

        return back()->with('status', 'Payout request rejected and the reserved balance was returned.');
    }

    public function markPaid(PayoutRequest $payoutRequest): RedirectResponse
    {
        $this->authorize('markPaid', $payoutRequest);
        $payoutRequest->markPaid();

        return back()->with('status', 'Payout request marked as paid.');
    }
}
