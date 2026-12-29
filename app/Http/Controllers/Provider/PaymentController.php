<?php

namespace App\Http\Controllers\Provider;

use App\Enums\PaymentStatus;
use App\Exceptions\PaymentNotAllowed;
use App\Http\Controllers\Controller;
use App\Models\Payment;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/**
 * F8, provider side: payments for your jobs with the platform commission
 * taken off, and cash payments waiting for your confirmation.
 */
class PaymentController extends Controller
{
    public function index(Request $request): View
    {
        $profile = $request->user()->providerProfile;
        $paid = $profile->payments()->where('status', PaymentStatus::Paid->value)->with('refunds')->get();

        return view('provider.payments.index', [
            'payments' => $profile->payments()
                ->whereIn('status', [PaymentStatus::Pending->value, PaymentStatus::Paid->value, PaymentStatus::Refunded->value])
                ->with(['refunds', 'booking.serviceRequest.service', 'booking.disputes', 'customer'])
                ->latest()
                ->paginate(15),
            'totals' => [
                'received' => $paid->sum(fn (Payment $payment) => $payment->refundableAmount()),
                'commission' => $paid->sum(fn (Payment $payment) => $payment->netCommission()),
            ],
        ]);
    }

    public function confirmCash(Payment $payment): RedirectResponse
    {
        Gate::authorize('confirmCash', $payment);

        try {
            $payment->confirmCash();
        } catch (PaymentNotAllowed $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('status', 'Cash payment of '.$payment->amountLabel().' confirmed. The customer has their receipt.');
    }
}
