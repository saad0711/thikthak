<?php

namespace App\Http\Controllers\Admin;

use App\Enums\PayoutStatus;
use App\Exceptions\PayoutNotAllowed;
use App\Http\Controllers\Controller;
use App\Models\PayoutRequest;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * F16, admin side: approve, reject and pay out providers' requests.
 */
class PayoutRequestController extends Controller
{
    public function index(Request $request): View
    {
        $status = PayoutStatus::tryFrom((string) $request->query('status'));

        return view('admin.payouts.index', [
            'currentStatus' => $status,
            'statuses' => [PayoutStatus::Pending, PayoutStatus::Approved, PayoutStatus::Paid, PayoutStatus::Rejected],
            'payoutRequests' => PayoutRequest::query()
                ->with('providerProfile.user')
                ->when($status, fn ($query) => $query->where('status', $status->value))
                ->latest('id')
                ->paginate(20)
                ->withQueryString(),
        ]);
    }

    public function approve(PayoutRequest $payoutRequest): RedirectResponse
    {
        $this->authorize('approve', $payoutRequest);

        return $this->handle(fn () => $payoutRequest->approve(), 'Payout approved. Send the money in bKash, then mark it as paid.');
    }

    public function reject(Request $request, PayoutRequest $payoutRequest): RedirectResponse
    {
        $this->authorize('reject', $payoutRequest);
        $validated = $request->validate(['reason' => ['required', 'string', 'min:5', 'max:500']]);

        return $this->handle(fn () => $payoutRequest->reject($validated['reason']), 'Payout rejected. The money is back in the provider\'s balance.');
    }

    public function markPaid(PayoutRequest $payoutRequest): RedirectResponse
    {
        $this->authorize('markPaid', $payoutRequest);

        return $this->handle(fn () => $payoutRequest->markPaid(), 'Payout marked as paid.');
    }

    private function handle(Closure $action, string $message): RedirectResponse
    {
        try {
            $action();
        } catch (PayoutNotAllowed $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('status', $message);
    }
}
