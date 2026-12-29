<?php

namespace App\Http\Controllers;

use App\Enums\PaymentStatus;
use App\Exceptions\PaymentNotAllowed;
use App\Models\Payment;
use App\Payments\GatewayManager;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Log;

/**
 * F8: where the payment gateway sends the customer back (success, fail or
 * cancel), plus its server-to-server notice (IPN).
 *
 * These routes run without the session and CSRF middleware (see routes/web.php):
 * the gateway posts from another site, and starting a new session there would
 * log the customer out. Nothing here trusts the post itself: a success only
 * counts once the gateway confirms it.
 */
class PaymentCallbackController extends Controller
{
    public function __construct(
        private readonly GatewayManager $gateways,
    ) {}

    public function __invoke(Request $request, string $outcome): RedirectResponse
    {
        $payment = Payment::query()->where('transaction_reference', (string) $request->input('tran_id'))->firstOrFail();

        if ($outcome === 'success') {
            // An unconfirmed "success" is treated as a failed attempt.
            if (! $this->settle($payment, $request->all())) {
                $payment->fail();
            }
        } elseif ($outcome === 'fail') {
            $payment->fail();
        } else {
            $payment->abandon();
        }

        return redirect()->route('payments.show', $payment);
    }

    public function ipn(Request $request): Response
    {
        $payment = Payment::query()->where('transaction_reference', (string) $request->input('tran_id'))->first();

        if ($payment !== null) {
            $this->settle($payment, $request->all());
        }

        return response('OK');
    }

    /**
     * @param  array<string, mixed>  $callback
     */
    private function settle(Payment $payment, array $callback): bool
    {
        $reference = $this->gateways->for($payment->gateway)->verify($payment, $callback);

        if ($reference === null) {
            return false;
        }

        try {
            $payment->markPaid($reference);
        } catch (PaymentNotAllowed) {
            // The booking is already settled by another attempt, so this money was
            // paid twice. Keep the gateway's reference so it can be given back there.
            if (in_array($payment->refresh()->status, [PaymentStatus::Cancelled, PaymentStatus::Failed], true)) {
                $payment->gateway_reference = $reference;
                $payment->save();
                Log::warning('A booking was paid twice; refund this payment at the gateway.', ['payment' => $payment->id]);
            }
        }

        return true;
    }
}
