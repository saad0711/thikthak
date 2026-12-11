<?php

namespace Tests\Feature\Payments;

use App\Enums\PaymentStatus;
use App\Enums\ServiceRequestMode;
use App\Enums\ServiceRequestStatus;
use App\Models\Booking;
use App\Models\Payment;
use App\Models\Service;
use App\Models\ServiceRequest;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\MakesProviders;
use Tests\TestCase;

/**
 * F8 with the SSLCommerz sandbox gateway. The sandbox's HTTP answers are faked,
 * so these tests run offline.
 */
class SslCommerzGatewayTest extends TestCase
{
    use MakesProviders, RefreshDatabase;

    private User $customer;

    private Booking $booking;

    /** What the faked validation API answers. */
    private array $validation = [];

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        $this->travelTo(CarbonImmutable::parse('2026-12-05 08:00'));
        config([
            'thikthak.payments.gateway' => 'sslcommerz',
            'thikthak.payments.sslcommerz.store_id' => 'thikt0000000000',
            'thikthak.payments.sslcommerz.store_password' => 'sandbox-password',
            'thikthak.payments.sslcommerz.base_url' => 'https://sandbox.sslcommerz.com',
        ]);

        $service = Service::factory()->create(['name' => 'AC servicing']);
        $provider = $this->makeProvider('CoolBreeze AC Care', 23.7940, 90.4140, 12, [[$service, 1100]]);
        $this->customer = User::factory()->customer()->create();
        $request = ServiceRequest::factory()->for($this->customer, 'customer')->create([
            'service_id' => $service->id,
            'status' => ServiceRequestStatus::Assigned,
            'request_mode' => ServiceRequestMode::Direct,
        ]);
        $this->booking = Booking::factory()->for($request)->for($provider, 'providerProfile')
            ->at(CarbonImmutable::parse('2026-12-04 10:00'))->inProgress()->create(['agreed_price' => 1100]);
        $this->booking->complete();
    }

    private function fakeSandbox(): void
    {
        Http::fake([
            'sandbox.sslcommerz.com/gwprocess/*' => Http::response([
                'status' => 'SUCCESS',
                'GatewayPageURL' => 'https://sandbox.sslcommerz.com/EasyCheckOut/testcde0123456789',
            ]),
            'sandbox.sslcommerz.com/validator/*' => fn () => Http::response($this->validation),
        ]);
    }

    public function test_the_customer_is_sent_to_the_sslcommerz_checkout(): void
    {
        $this->fakeSandbox();

        $this->actingAs($this->customer)->post(route('payments.store', $this->booking), ['method' => 'online'])
            ->assertRedirect('https://sandbox.sslcommerz.com/EasyCheckOut/testcde0123456789');

        $payment = Payment::sole();
        $this->assertSame('sslcommerz', $payment->gateway);
        Http::assertSent(fn (Request $request) => str_contains($request->url(), '/gwprocess/v4/api.php')
            && $request['tran_id'] === $payment->transaction_reference
            && $request['total_amount'] === '1100.00'
            && $request['currency'] === 'BDT'
            && $request['success_url'] === route('payments.callback', 'success'));
    }

    public function test_a_payment_is_paid_only_after_the_validation_api_confirms_it(): void
    {
        $this->fakeSandbox();
        $this->actingAs($this->customer)->post(route('payments.store', $this->booking), ['method' => 'online']);
        $payment = Payment::sole();

        $this->validation = [
            'status' => 'VALID',
            'tran_id' => $payment->transaction_reference,
            'amount' => '1100.00',
            'currency' => 'BDT',
            'val_id' => '2612051234567AbCdEf',
        ];

        $this->post(route('payments.callback', 'success'), ['tran_id' => $payment->transaction_reference, 'val_id' => '2612051234567AbCdEf'])
            ->assertRedirect(route('payments.show', $payment));

        $payment->refresh();
        $this->assertSame(PaymentStatus::Paid, $payment->status);
        $this->assertSame('2612051234567AbCdEf', $payment->gateway_reference);
        $this->assertSame('Online (SSLCommerz sandbox)', $payment->methodLabel());
    }

    public function test_a_validation_with_the_wrong_amount_is_rejected(): void
    {
        $this->fakeSandbox();
        $this->actingAs($this->customer)->post(route('payments.store', $this->booking), ['method' => 'online']);
        $payment = Payment::sole();

        $this->validation = ['status' => 'VALID', 'tran_id' => $payment->transaction_reference, 'amount' => '10.00', 'currency' => 'BDT'];
        $this->post(route('payments.callback', 'success'), ['tran_id' => $payment->transaction_reference, 'val_id' => 'X1']);

        $this->assertSame(PaymentStatus::Failed, $payment->fresh()->status);
    }

    public function test_the_ipn_also_settles_the_payment(): void
    {
        $this->fakeSandbox();
        $this->actingAs($this->customer)->post(route('payments.store', $this->booking), ['method' => 'online']);
        $payment = Payment::sole();

        $this->validation = ['status' => 'VALIDATED', 'tran_id' => $payment->transaction_reference, 'amount' => '1100.00', 'currency' => 'BDT'];
        $this->post(route('payments.ipn'), ['tran_id' => $payment->transaction_reference, 'val_id' => 'IPN1'])->assertOk();

        $this->assertSame(PaymentStatus::Paid, $payment->fresh()->status);
    }

    public function test_when_the_gateway_refuses_to_start_the_customer_can_pay_another_way(): void
    {
        Http::fake(['sandbox.sslcommerz.com/*' => Http::response(['status' => 'FAILED', 'failedreason' => 'Store Credential Error'])]);

        $this->actingAs($this->customer)->post(route('payments.store', $this->booking), ['method' => 'online'])
            ->assertRedirect(route('bookings.show', $this->booking))
            ->assertSessionHas('error');

        $this->assertSame(PaymentStatus::Failed, Payment::sole()->status);
        $this->assertTrue($this->booking->fresh()->canBePaid());
    }

    public function test_without_credentials_the_test_gateway_is_used(): void
    {
        config(['thikthak.payments.sslcommerz.store_id' => null]);
        Http::fake();

        $this->actingAs($this->customer)->post(route('payments.store', $this->booking), ['method' => 'online'])
            ->assertRedirect(route('payments.gateway.test', Payment::sole()));
        Http::assertNothingSent();
    }
}
