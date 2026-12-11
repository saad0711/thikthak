<?php

namespace App\Http\Controllers\Admin;

use App\Enums\PaymentStatus;
use App\Exceptions\PaymentNotAllowed;
use App\Http\Controllers\Controller;
use App\Http\Requests\Payments\RefundPaymentRequest;
use App\Models\Payment;
use App\Models\Refund;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

/**
 * F8, admin side: every payment, the platform's commission, and refunds.
 */
class PaymentController extends Controller
{
    public function index(): View
    {
        $paid = Payment::query()->where('status', PaymentStatus::Paid->value);

        return view('admin.payments.index', [
            'payments' => Payment::query()
                ->whereIn('status', [PaymentStatus::Pending->value, PaymentStatus::Paid->value, PaymentStatus::Refunded->value])
                ->with(['booking.serviceRequest.service', 'customer', 'providerProfile.user'])
                ->latest()
                ->paginate(20),
            'totals' => [
                'volume' => (float) (clone $paid)->sum('amount'),
                'commission' => (float) (clone $paid)->sum('commission'),
                'refunded' => (float) Refund::query()->sum('amount'),
            ],
        ]);
    }

    public function refund(RefundPaymentRequest $request, Payment $payment): RedirectResponse
    {
        try {
            $payment->refund($request->user(), $request->validated('reason'));
        } catch (PaymentNotAllowed $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('status', 'Refunded '.$payment->amountLabel().' to '.$payment->customer->name.'. The commission on it is reversed.');
    }
}
