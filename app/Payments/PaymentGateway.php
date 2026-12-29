<?php

namespace App\Payments;

use App\Models\Payment;

/**
 * F8: an online payment gateway with a hosted checkout page.
 *
 * The customer is sent to the gateway's page; the gateway then sends them
 * back to our success, fail or cancel address, and we ask the gateway to
 * confirm the payment before trusting it.
 */
interface PaymentGateway
{
    /** Stored on the payment, e.g. "sslcommerz". */
    public function name(): string;

    /**
     * Start a checkout for the payment and return the page to send the customer to.
     *
     * @throws \App\Exceptions\PaymentGatewayError
     */
    public function checkoutUrl(Payment $payment): string;

    /**
     * Confirm with the gateway that a "success" callback is genuine and matches
     * the payment. Returns the gateway's reference for the payment, or null.
     *
     * @param  array<string, mixed>  $callback
     */
    public function verify(Payment $payment, array $callback): ?string;
}
