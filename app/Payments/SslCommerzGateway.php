<?php

namespace App\Payments;

use App\Exceptions\PaymentGatewayError;
use App\Models\Payment;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/**
 * F8: the SSLCommerz sandbox (https://developer.sslcommerz.com).
 *
 * 1. checkoutUrl() opens a session (POST /gwprocess/v4/api.php) and returns
 *    the hosted payment page (GatewayPageURL).
 * 2. After paying, SSLCommerz posts to our success address with a val_id.
 * 3. verify() asks the validation API whether that val_id is VALID for this
 *    transaction and amount; only then is the payment marked Paid.
 *
 * Needs a free sandbox store: set SSLCOMMERZ_STORE_ID and
 * SSLCOMMERZ_STORE_PASSWORD in .env, and PAYMENT_GATEWAY=sslcommerz.
 */
class SslCommerzGateway implements PaymentGateway
{
    public function __construct(
        private readonly string $storeId,
        private readonly string $storePassword,
        private readonly string $baseUrl,
    ) {}

    public function name(): string
    {
        return 'sslcommerz';
    }

    public function checkoutUrl(Payment $payment): string
    {
        $payment->loadMissing(['customer', 'booking.serviceRequest.service']);
        $customer = $payment->customer;
        $request = $payment->booking->serviceRequest;

        try {
            $response = Http::asForm()->timeout(20)->post($this->baseUrl.'/gwprocess/v4/api.php', [
                'store_id' => $this->storeId,
                'store_passwd' => $this->storePassword,
                'total_amount' => number_format((float) $payment->amount, 2, '.', ''),
                'currency' => 'BDT',
                'tran_id' => $payment->transaction_reference,
                'success_url' => route('payments.callback', 'success'),
                'fail_url' => route('payments.callback', 'fail'),
                'cancel_url' => route('payments.callback', 'cancel'),
                'ipn_url' => route('payments.ipn'),
                'product_name' => $request->service->name,
                'product_category' => 'Home service',
                'product_profile' => 'non-physical-goods',
                'shipping_method' => 'NO',
                'num_of_item' => 1,
                'cus_name' => $customer->name,
                'cus_email' => $customer->email,
                'cus_phone' => $customer->phone ?: '01700000000',
                'cus_add1' => $request->area_name,
                'cus_city' => 'Dhaka',
                'cus_country' => 'Bangladesh',
                'value_a' => (string) $payment->getKey(),
            ]);
        } catch (ConnectionException) {
            throw PaymentGatewayError::because('no connection');
        }

        $body = $response->json() ?? [];

        if (($body['status'] ?? null) !== 'SUCCESS' || empty($body['GatewayPageURL'])) {
            throw PaymentGatewayError::because($body['failedreason'] ?? 'unexpected answer');
        }

        return $body['GatewayPageURL'];
    }

    public function verify(Payment $payment, array $callback): ?string
    {
        $valId = (string) ($callback['val_id'] ?? '');
        if ($valId === '') {
            return null;
        }

        try {
            $result = Http::timeout(20)->get($this->baseUrl.'/validator/api/validationserverAPI.php', [
                'val_id' => $valId,
                'store_id' => $this->storeId,
                'store_passwd' => $this->storePassword,
                'v' => 1,
                'format' => 'json',
            ])->json() ?? [];
        } catch (ConnectionException) {
            return null;
        }

        $valid = in_array($result['status'] ?? null, ['VALID', 'VALIDATED'], true)
            && ($result['tran_id'] ?? null) === $payment->transaction_reference
            && ($result['currency'] ?? 'BDT') === 'BDT'
            && abs((float) ($result['amount'] ?? 0) - (float) $payment->amount) < 0.01;

        return $valid ? $valId : null;
    }
}
