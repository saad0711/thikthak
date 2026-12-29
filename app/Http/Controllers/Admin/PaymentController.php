<?php

namespace App\Http\Controllers\Admin;

use App\Enums\PaymentStatus;
use App\Exceptions\PaymentNotAllowed;
use App\Http\Controllers\Controller;
use App\Http\Requests\Payments\RefundPaymentRequest;
use App\Models\Payment;
use App\Models\Refund;
use App\Support\Money;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

/**
 * F8, admin side: every payment, the platform's commission, and refunds.
 */
class PaymentController extends Controller
{
    public function index(): View
    {
        $paid = Payment::query()->where('status', PaymentStatus::Paid->value)->with('refunds')->get();

        return view('admin.payments.index', [
            'payments' => Payment::query()
                ->whereIn('status', [PaymentStatus::Pending->value, PaymentStatus::Paid->value, PaymentStatus::Refunded->value])
                ->with(['refunds', 'booking.serviceRequest.service', 'customer', 'providerProfile.user'])
                ->latest()
                ->paginate(20),
            'totals' => [
                'volume' => $paid->sum(fn (Payment $payment) => $payment->refundableAmount()),
                'commission' => $paid->sum(fn (Payment $payment) => $payment->netCommission()),
                'refunded' => (float) Refund::query()->sum('amount'),
            ],
        ]);
    }

    public function refund(RefundPaymentRequest $request, Payment $payment): RedirectResponse
    {
        try {
            $refund = $payment->refund($request->user(), $request->validated('reason'));
        } catch (PaymentNotAllowed $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('status', 'Refunded '.Money::bdt($refund->amount).' to '.$payment->customer->name.'. The commission on it is reversed.');
    }
}
