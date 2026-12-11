<?php

namespace App\Payments;

use App\Models\Payment;
use Illuminate\Support\Str;

/**
 * F8: ThikThak's own sandbox checkout, for development, tests and demos
 * without a gateway account. No card details are asked for and no money moves.
 *
 * It behaves like a hosted gateway: the checkout page posts back to the same
 * callback addresses SSLCommerz uses, with a signature only the server can
 * make, so a forged "success" is rejected just like an unconfirmed one.
 */
class TestGateway implements PaymentGateway
{
    public function name(): string
    {
        return 'test';
    }

    public function checkoutUrl(Payment $payment): string
    {
        return route('payments.gateway.test', $payment);
    }

    /**
     * The fields the test checkout page posts back.
     *
     * @return array{tran_id: string, val_id: string, signature: string}
     */
    public function callbackFields(Payment $payment): array
    {
        $valId = 'TEST'.Str::upper(Str::random(10));

        return [
            'tran_id' => $payment->transaction_reference,
            'val_id' => $valId,
            'signature' => $this->sign($payment->transaction_reference, $valId),
        ];
    }

    public function verify(Payment $payment, array $callback): ?string
    {
        $valId = (string) ($callback['val_id'] ?? '');
        $signature = (string) ($callback['signature'] ?? '');

        if ($valId === '' || ! hash_equals($this->sign($payment->transaction_reference, $valId), $signature)) {
            return null;
        }

        return $valId;
    }

    private function sign(string $tranId, string $valId): string
    {
        return hash_hmac('sha256', $tranId.'|'.$valId, (string) config('app.key'));
    }
}
