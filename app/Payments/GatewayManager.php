<?php

namespace App\Payments;

/**
 * F8: picks the payment gateway. "sslcommerz" needs sandbox credentials in
 * .env; without them, or with "test", ThikThak's own test gateway is used.
 */
class GatewayManager
{
    /**
     * The gateway for a new payment (no name), or the one a payment was started with.
     */
    public function for(?string $name = null): PaymentGateway
    {
        $name ??= config('thikthak.payments.gateway');
        $ssl = config('thikthak.payments.sslcommerz');

        if ($name === 'sslcommerz' && filled($ssl['store_id']) && filled($ssl['store_password'])) {
            return new SslCommerzGateway($ssl['store_id'], $ssl['store_password'], rtrim($ssl['base_url'], '/'));
        }

        return new TestGateway;
    }
}
