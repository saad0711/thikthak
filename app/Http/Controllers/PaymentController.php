<?php

namespace App\Http\Controllers;

use App\Enums\PaymentMethod;
use App\Exceptions\PaymentGatewayError;
use App\Exceptions\PaymentNotAllowed;
use App\Http\Requests\Payments\PayBookingRequest;
use App\Models\Booking;
use App\Models\Payment;
use App\Payments\GatewayManager;
use App\Payments\TestGateway;
use App\Services\NotificationDispatcher;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/**
 * F8, customer side: pay for a finished job online or in cash, see the
 * payment and its receipt, and keep a payment history.
 */
class PaymentController extends Controller
{
    public function __construct(
        private readonly GatewayManager $gateways,
    ) {}

    public function index(Request $request): View
    {
        return view('payments.index', [
            'payments' => Payment::query()
                ->where('customer_id', $request->user()->id)
                ->with(['booking.serviceRequest.service', 'providerProfile.user'])
                ->latest()
                ->paginate(15),
        ]);
    }

    public function store(PayBookingRequest $request, Booking $booking): RedirectResponse
    {
        $method = $request->paymentMethod();
        $gateway = $this->gateways->for();

        try {
            // F9: a booking discounted to ৳0 before codes settled it automatically.
            if ($booking->payable() <= 0) {
                Payment::settleFree($booking);

                return redirect()->route('bookings.show', $booking)
                    ->with('status', 'There is nothing to pay, so this booking is marked as paid.');
            }

            $payment = Payment::initiate($booking, $method, $gateway->name());
        } catch (PaymentNotAllowed $e) {
            return redirect()->route('bookings.show', $booking)->with('error', $e->getMessage());
        }

        if ($method === PaymentMethod::Cash) {
            if ($payment->wasRecentlyCreated) {
                app(NotificationDispatcher::class)->send(
                    $payment->providerProfile->user,
                    'payment.cash',
                    $request->user()->name.' will pay you '.$payment->amountLabel().' in cash. Confirm it once you have the money.',
                    route('provider.payments.index', absolute: false),
                );
            }

            return redirect()->route('bookings.show', $booking)
                ->with('status', 'Pay '.$payment->amountLabel().' in cash to the provider. Once they confirm it, your receipt appears here.');
        }

        try {
            return redirect()->away($gateway->checkoutUrl($payment));
        } catch (PaymentGatewayError $e) {
            $payment->fail();

            return redirect()->route('bookings.show', $booking)->with('error', $e->getMessage());
        }
    }

    /**
     * The payment's page: the on-screen receipt once paid, or what to do next.
     */
    public function show(Payment $payment): View
    {
        Gate::authorize('view', $payment);

        return view('payments.show', [
            'payment' => $payment->load(['booking.serviceRequest.service', 'providerProfile.user', 'customer', 'refunds']),
        ]);
    }

    public function receipt(Payment $payment): Response
    {
        Gate::authorize('view', $payment);
        abort_unless($payment->hasReceipt(), 404);

        return response($payment->receiptPdf(), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="ThikThak-'.$payment->receipt_number.'.pdf"',
        ]);
    }

    /**
     * ThikThak's own sandbox checkout page (the test gateway).
     */
    public function testGateway(Payment $payment): View
    {
        Gate::authorize('view', $payment);
        abort_unless($payment->gateway === 'test' && $payment->method === PaymentMethod::Online, 404);

        return view('payments.test-gateway', [
            'payment' => $payment->load('booking.serviceRequest.service', 'providerProfile.user'),
            'fields' => app(TestGateway::class)->callbackFields($payment),
        ]);
    }
}
