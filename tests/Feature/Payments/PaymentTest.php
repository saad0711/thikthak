<?php

namespace Tests\Feature\Payments;

use App\Enums\BookingStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Enums\ServiceRequestMode;
use App\Enums\ServiceRequestStatus;
use App\Models\Booking;
use App\Models\Payment;
use App\Models\ProviderProfile;
use App\Models\Refund;
use App\Models\Service;
use App\Models\ServiceRequest;
use App\Models\User;
use App\Payments\TestGateway;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\MakesProviders;
use Tests\TestCase;

/**
 * F8 Online Payments & Digital Receipts, with ThikThak's test gateway.
 * The clock is fixed at Saturday 5 December 2026, 08:00; the job was on
 * Friday at 10:00 and cost ৳900 (10% platform commission).
 */
class PaymentTest extends TestCase
{
    use MakesProviders, RefreshDatabase;

    private ProviderProfile $provider;

    private User $customer;

    private Booking $booking;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        $this->travelTo(CarbonImmutable::parse('2026-12-05 08:00'));
        config(['thikthak.payments.gateway' => 'test']);

        $service = Service::factory()->create(['name' => 'Pipe leak repair']);
        $this->provider = $this->makeProvider('Mirpur Plumber', 23.8069, 90.3687, 10, [[$service, 900]]);
        $this->customer = User::factory()->customer()->create(['name' => 'Nadia Rahman']);

        $request = ServiceRequest::factory()->for($this->customer, 'customer')->create([
            'service_id' => $service->id,
            'status' => ServiceRequestStatus::Assigned,
            'request_mode' => ServiceRequestMode::Direct,
        ]);
        $this->booking = Booking::factory()->for($request)->for($this->provider, 'providerProfile')
            ->at(CarbonImmutable::parse('2026-12-04 10:00'))->inProgress()->create(['agreed_price' => 900]);
    }

    private function finishJob(): void
    {
        $this->actingAs($this->provider->user)->post(route('provider.bookings.complete', $this->booking));
        $this->booking->refresh();
    }

    private function payOnline(): Payment
    {
        $this->actingAs($this->customer)->post(route('payments.store', $this->booking), ['method' => 'online']);

        return Payment::query()->latest('id')->firstOrFail();
    }

    public function test_the_provider_marks_the_job_done_once_its_time_has_come(): void
    {
        $future = Booking::factory()->for($this->provider, 'providerProfile')->at(CarbonImmutable::parse('2026-12-06 10:00'))->create();
        $this->actingAs($this->provider->user)->post(route('provider.bookings.complete', $future))->assertForbidden();

        $this->actingAs($this->provider->user)->post(route('provider.bookings.complete', $this->booking))
            ->assertSessionHas('status', 'Marked as done. The customer can now pay ৳900.');

        $this->booking->refresh();
        $this->assertSame(BookingStatus::Completed, $this->booking->status);
        $this->assertSame(ServiceRequestStatus::Completed, $this->booking->serviceRequest->status);

        $this->actingAs($this->customer)->get(route('bookings.show', $this->booking))
            ->assertSee('Pay ৳900 online')
            ->assertSee('Pay in cash');
    }

    public function test_the_customer_cannot_pay_before_the_job_is_done(): void
    {
        $this->actingAs($this->customer)->post(route('payments.store', $this->booking), ['method' => 'online'])->assertForbidden();
        $this->assertSame(0, Payment::count());
    }

    public function test_an_online_payment_through_the_test_gateway_is_recorded_with_commission_and_a_pdf_receipt(): void
    {
        $this->finishJob();

        $this->actingAs($this->customer)->post(route('payments.store', $this->booking), ['method' => 'online'])
            ->assertRedirect(route('payments.gateway.test', Payment::sole()));

        $payment = Payment::sole();
        $this->assertSame(PaymentStatus::Pending, $payment->status);
        $this->assertSame(PaymentMethod::Online, $payment->method);
        $this->assertSame('900.00', $payment->amount);
        $this->assertSame('90.00', $payment->commission);

        $this->actingAs($this->customer)->get(route('payments.gateway.test', $payment))
            ->assertOk()->assertSee('Test mode')->assertSee('Pay ৳900');

        // The test checkout posts back like a real gateway would.
        $this->post(route('payments.callback', 'success'), app(TestGateway::class)->callbackFields($payment))
            ->assertRedirect(route('payments.show', $payment));

        $payment->refresh();
        $this->assertSame(PaymentStatus::Paid, $payment->status);
        $this->assertSame('2026-12-05 08:00', $payment->settled_at->format('Y-m-d H:i'));
        $this->assertSame('RCPT-2026-'.str_pad((string) $payment->id, 6, '0', STR_PAD_LEFT), $payment->receipt_number);
        $this->assertStringStartsWith('TEST', $payment->gateway_reference);
        Storage::disk('local')->assertExists($payment->receipt_path);

        $this->actingAs($this->customer)->get(route('payments.show', $payment))->assertSee('Payment received');
        $receipt = $this->actingAs($this->customer)->get(route('payments.receipt', $payment));
        $receipt->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringStartsWith('%PDF-1.4', $receipt->getContent());
        $this->assertStringContainsString('Nadia Rahman', $receipt->getContent());
        $this->assertStringContainsString('BDT 900.00', $receipt->getContent());

        $this->actingAs($this->customer)->get(route('bookings.show', $this->booking))->assertSee('Download PDF receipt');
    }

    public function test_the_gateway_callback_does_not_start_a_session(): void
    {
        $this->finishJob();
        $payment = $this->payOnline();

        $this->post(route('payments.callback', 'success'), app(TestGateway::class)->callbackFields($payment))
            ->assertCookieMissing(config('session.cookie'));
    }

    public function test_a_forged_success_is_not_trusted(): void
    {
        $this->finishJob();
        $payment = $this->payOnline();

        $this->post(route('payments.callback', 'success'), [
            'tran_id' => $payment->transaction_reference,
            'val_id' => 'TESTFORGED01',
            'signature' => str_repeat('0', 64),
        ]);

        $this->assertSame(PaymentStatus::Failed, $payment->fresh()->status);
        $this->assertTrue($this->booking->fresh()->canBePaid());
    }

    public function test_a_failed_or_cancelled_checkout_can_be_tried_again(): void
    {
        $this->finishJob();

        $first = $this->payOnline();
        $this->post(route('payments.callback', 'fail'), ['tran_id' => $first->transaction_reference]);
        $this->assertSame(PaymentStatus::Failed, $first->fresh()->status);
        $this->actingAs($this->customer)->get(route('payments.show', $first))->assertSee('Try again');

        $second = $this->payOnline();
        $this->post(route('payments.callback', 'cancel'), ['tran_id' => $second->transaction_reference]);
        $this->assertSame(PaymentStatus::Cancelled, $second->fresh()->status);

        $third = $this->payOnline();
        $this->post(route('payments.callback', 'success'), app(TestGateway::class)->callbackFields($third));
        $this->assertSame(PaymentStatus::Paid, $third->fresh()->status);
    }

    public function test_cash_counts_as_paid_only_when_the_provider_confirms_it(): void
    {
        $this->finishJob();

        $this->actingAs($this->customer)->post(route('payments.store', $this->booking), ['method' => 'cash'])
            ->assertRedirect(route('bookings.show', $this->booking));
        $payment = Payment::sole();
        $this->assertSame(PaymentMethod::Cash, $payment->method);
        $this->assertSame(PaymentStatus::Pending, $payment->status);
        $this->assertNull($payment->gateway);

        $this->actingAs($this->customer)->get(route('bookings.show', $this->booking))
            ->assertSee('Waiting for Mirpur Plumber to confirm your cash payment of ৳900.');

        // Only the booked provider can confirm.
        $other = $this->makeProvider('Someone Else', 23.8069, 90.3687, 10);
        $this->actingAs($other->user)->post(route('provider.payments.confirm-cash', $payment))->assertForbidden();
        $this->actingAs($this->customer)->post(route('provider.payments.confirm-cash', $payment))->assertForbidden();

        $this->actingAs($this->provider->user)->get(route('provider.bookings.index', ['tab' => 'past']))
            ->assertSee('Confirm ৳900 cash received');
        $this->actingAs($this->provider->user)->post(route('provider.payments.confirm-cash', $payment))
            ->assertSessionHas('status', 'Cash payment of ৳900 confirmed. The customer has their receipt.');

        $payment->refresh();
        $this->assertSame(PaymentStatus::Paid, $payment->status);
        Storage::disk('local')->assertExists($payment->receipt_path);
    }

    public function test_a_booking_is_paid_only_once(): void
    {
        $this->finishJob();
        $payment = $this->payOnline();
        $this->post(route('payments.callback', 'success'), app(TestGateway::class)->callbackFields($payment));

        $this->actingAs($this->customer)->post(route('payments.store', $this->booking), ['method' => 'cash'])->assertForbidden();
        $this->assertSame(1, Payment::count());
    }

    public function test_an_admin_can_refund_a_paid_payment_and_the_commission_is_reversed(): void
    {
        $this->finishJob();
        $payment = $this->payOnline();
        $this->post(route('payments.callback', 'success'), app(TestGateway::class)->callbackFields($payment));

        $this->actingAs($this->customer)->post(route('admin.payments.refund', $payment), ['reason' => 'Leak came back'])->assertForbidden();

        $admin = User::factory()->admin()->create();
        $this->actingAs($admin)->post(route('admin.payments.refund', $payment), ['reason' => ''])->assertSessionHasErrors('reason');
        $this->actingAs($admin)->post(route('admin.payments.refund', $payment), ['reason' => 'The leak came back the next day.'])
            ->assertSessionHas('status');

        $this->assertSame(PaymentStatus::Refunded, $payment->fresh()->status);
        $refund = Refund::sole();
        $this->assertSame('900.00', $refund->amount);
        $this->assertSame('90.00', $refund->commission_reversal);
        $this->assertSame('processed', $refund->status);
        $this->assertTrue($refund->processor->is($admin));

        // Refunded once only.
        $this->actingAs($admin)->post(route('admin.payments.refund', $payment), ['reason' => 'Again please'])->assertForbidden();
    }

    public function test_payment_history_pages_show_amounts_and_the_providers_share(): void
    {
        $this->finishJob();
        $payment = $this->payOnline();
        $this->post(route('payments.callback', 'success'), app(TestGateway::class)->callbackFields($payment));

        $this->actingAs($this->customer)->get(route('payments.index'))
            ->assertOk()->assertSee('Pipe leak repair')->assertSee('৳900')->assertSee('Receipt (PDF)');

        $this->actingAs($this->provider->user)->get(route('provider.payments.index'))
            ->assertOk()->assertSee('৳810')->assertSee('৳90');

        $this->actingAs(User::factory()->admin()->create())->get(route('admin.payments.index'))
            ->assertOk()->assertSee('Commission earned')->assertSee('৳90');
    }

    public function test_only_the_people_on_the_payment_can_see_it_or_its_receipt(): void
    {
        $this->finishJob();
        $payment = $this->payOnline();
        $this->post(route('payments.callback', 'success'), app(TestGateway::class)->callbackFields($payment));

        $stranger = User::factory()->customer()->create();
        $this->actingAs($stranger)->get(route('payments.show', $payment))->assertForbidden();
        $this->actingAs($stranger)->get(route('payments.receipt', $payment))->assertForbidden();

        $this->actingAs($this->provider->user)->get(route('payments.receipt', $payment))->assertOk();
    }

    public function test_an_online_payment_finished_after_switching_to_cash_still_counts(): void
    {
        $this->finishJob();
        $online = $this->payOnline();
        $fields = app(TestGateway::class)->callbackFields($online);
        $this->post(route('payments.store', $this->booking), ['method' => 'cash']);
        $cash = Payment::query()->latest('id')->firstOrFail();

        $this->post(route('payments.callback', 'success'), $fields)->assertRedirect(route('payments.show', $online));

        $this->assertSame(PaymentStatus::Paid, $online->fresh()->status);
        $this->assertNotNull($online->fresh()->receipt_path);
        $this->assertSame(PaymentStatus::Cancelled, $cash->fresh()->status);

        // So the provider can't collect it again in cash.
        $this->actingAs($this->provider->user)->post(route('provider.payments.confirm-cash', $cash));
        $this->assertSame(1, Payment::query()->where('status', PaymentStatus::Paid->value)->count());
    }

    public function test_an_online_payment_after_cash_was_confirmed_keeps_its_reference_for_a_refund(): void
    {
        $this->finishJob();
        $online = $this->payOnline();
        $fields = app(TestGateway::class)->callbackFields($online);
        $this->post(route('payments.store', $this->booking), ['method' => 'cash']);
        $cash = Payment::query()->latest('id')->firstOrFail();
        $this->actingAs($this->provider->user)->post(route('provider.payments.confirm-cash', $cash));

        $this->post(route('payments.callback', 'success'), $fields);

        $this->assertSame(PaymentStatus::Paid, $cash->fresh()->status);
        $this->assertSame(PaymentStatus::Cancelled, $online->fresh()->status);
        $this->assertSame($fields['val_id'], $online->fresh()->gateway_reference);
    }

    public function test_a_forged_success_cannot_revive_a_cancelled_payment(): void
    {
        $this->finishJob();
        $online = $this->payOnline();
        $this->post(route('payments.callback', 'cancel'), ['tran_id' => $online->transaction_reference]);

        $this->post(route('payments.callback', 'success'), ['tran_id' => $online->transaction_reference, 'val_id' => 'FAKE', 'signature' => 'nope']);

        $this->assertSame(PaymentStatus::Cancelled, $online->fresh()->status);
    }
}
