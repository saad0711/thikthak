<?php

namespace Tests\Feature;

use App\Enums\DisputeResolutionAction;
use App\Enums\EarningState;
use App\Enums\PaymentMethod;
use App\Enums\PayoutStatus;
use App\Exceptions\PayoutNotAllowed;
use App\Models\Booking;
use App\Models\Dispute;
use App\Models\Payment;
use App\Models\PayoutRequest;
use App\Models\ProviderProfile;
use App\Models\Service;
use App\Models\User;
use App\Payments\TestGateway;
use App\Services\ProviderEarningsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\MakesProviders;
use Tests\TestCase;

/**
 * F16 Earnings & Payouts. The commission is 10%.
 */
class PayoutRequestTest extends TestCase
{
    use MakesProviders, RefreshDatabase;

    private ProviderProfile $provider;

    private User $customer;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        $this->provider = $this->makeProvider('Rahim', 23.7465, 90.3760, 8, [[Service::factory()->create(), 2000]]);
        $this->customer = User::factory()->customer()->create();
        $this->admin = User::factory()->admin()->create();
    }

    private function completedJob(float $price = 2000): Booking
    {
        return Booking::factory()->completed(confirmed: true)->create([
            'customer_id' => $this->customer->id,
            'provider_profile_id' => $this->provider->id,
            'agreed_price' => $price,
        ]);
    }

    private function paidJob(float $price = 2000, PaymentMethod $method = PaymentMethod::Online, int $daysAgo = 8): Payment
    {
        $payment = Payment::initiate($this->completedJob($price), $method, 'test');
        $payment->markPaid();
        $payment->forceFill(['settled_at' => now()->subDays($daysAgo)])->save();

        return $payment;
    }

    private function balances(): array
    {
        return app(ProviderEarningsService::class)->balances($this->provider);
    }

    public function test_online_money_is_on_hold_after_payment_then_becomes_available(): void
    {
        $booking = $this->completedJob();
        $this->actingAs($this->customer)->post(route('payments.store', $booking), ['method' => 'online']);
        $this->post(route('payments.callback', 'success'), app(TestGateway::class)->callbackFields($booking->payments()->sole()));

        $this->assertSame(1800.0, $this->provider->pendingBalance());
        $this->assertSame(0.0, $this->provider->availableBalance());

        $this->travel(7)->days();
        $this->travel(1)->minutes();

        $this->assertSame(0.0, $this->provider->pendingBalance());
        $this->assertSame(1800.0, $this->provider->availableBalance());
    }

    public function test_a_cash_job_only_takes_the_commission_off_the_balance(): void
    {
        $this->paidJob();
        $cash = $this->paidJob(1000, PaymentMethod::Cash, daysAgo: 0);

        $this->assertSame(EarningState::Cash, $cash->earningState());
        $this->assertSame(1700.0, $this->provider->availableBalance());
    }

    public function test_refunds_come_off_the_balance_even_after_a_payout(): void
    {
        $payment = $this->paidJob();
        $payment->refund($this->admin, 'Half the work was missing.', 1000.0);
        $this->assertSame(900.0, $this->provider->availableBalance());

        $this->provider->requestPayout(900, '01712345678');
        $payment->fresh()->refund($this->admin, 'The rest failed as well.');

        $this->assertSame(-900.0, $this->provider->availableBalance());
    }

    public function test_an_open_dispute_freezes_the_job_until_it_is_decided(): void
    {
        $payment = $this->paidJob();
        $dispute = Dispute::submit($payment->booking, $this->customer, 'The fan stopped working the next day.');

        $this->assertSame(1800.0, $this->balances()['frozen']);
        $this->actingAs($this->provider->user)
            ->post(route('provider.payout-requests.store'), ['amount' => 500, 'bkash_number' => '01712345678'])
            ->assertSessionHasErrors('amount');
        $this->assertDatabaseCount('payout_requests', 0);

        $dispute->resolve($this->admin, DisputeResolutionAction::PartialRefund, 'Half the price goes back.', 1000.0);

        $this->assertSame(0.0, $this->balances()['frozen']);
        $this->assertSame(900.0, $this->provider->availableBalance());
    }

    public function test_a_payout_needs_the_minimum_enough_balance_and_a_bkash_number(): void
    {
        $this->paidJob();
        $send = fn (array $data) => $this->actingAs($this->provider->user)->post(route('provider.payout-requests.store'), $data);

        $send(['amount' => 499, 'bkash_number' => '01712345678'])->assertSessionHasErrors('amount');
        $send(['amount' => 1801, 'bkash_number' => '01712345678'])->assertSessionHasErrors('amount');
        $send(['amount' => 500, 'bkash_number' => '12345'])->assertSessionHasErrors('bkash_number');
        $this->assertDatabaseCount('payout_requests', 0);

        $send(['amount' => 1500, 'bkash_number' => '01712345678'])->assertRedirect(route('provider.earnings.index'))->assertSessionHasNoErrors();

        // The amount is set aside at once, so it can't be asked for twice.
        $this->assertSame(PayoutStatus::Pending, PayoutRequest::sole()->status);
        $this->assertSame(300.0, $this->provider->availableBalance());
    }

    public function test_an_admin_approves_and_pays_and_the_provider_is_told(): void
    {
        $this->paidJob();
        $payout = $this->provider->requestPayout(1500, '01712345678');

        $this->actingAs($this->provider->user)->post(route('admin.payout-requests.approve', $payout))->assertForbidden();

        $this->actingAs($this->admin)->post(route('admin.payout-requests.mark-paid', $payout))->assertSessionHas('error');
        $this->actingAs($this->admin)->post(route('admin.payout-requests.approve', $payout))->assertSessionHas('status');
        $this->actingAs($this->admin)->post(route('admin.payout-requests.mark-paid', $payout))->assertSessionHas('status');
        $this->actingAs($this->admin)->post(route('admin.payout-requests.reject', $payout), ['reason' => 'Too late now'])->assertSessionHas('error');

        $this->assertSame(PayoutStatus::Paid, $payout->fresh()->status);
        $this->assertSame(300.0, $this->provider->availableBalance());
        $this->assertSame(['payout.approved', 'payout.paid'], $this->provider->user->appNotifications()->where('event_type', 'like', 'payout.%')->orderBy('id')->pluck('event_type')->all());
    }

    public function test_a_rejected_payout_returns_the_money_once(): void
    {
        $this->paidJob();
        $payout = $this->provider->requestPayout(1500, '01712345678');

        foreach (['status', 'error'] as $result) {
            $this->actingAs($this->admin)->post(route('admin.payout-requests.reject', $payout), ['reason' => 'Wrong bKash number.'])->assertSessionHas($result);
        }

        $this->assertSame('Wrong bKash number.', $payout->fresh()->rejection_reason);
        $this->assertSame(1800.0, $this->provider->availableBalance());
    }

    public function test_a_payout_the_balance_no_longer_covers_cannot_be_approved(): void
    {
        $payment = $this->paidJob();
        $payout = $this->provider->requestPayout(1500, '01712345678');
        $payment->refund($this->admin, 'The customer was right.');

        $this->expectException(PayoutNotAllowed::class);
        $payout->approve();
    }

    public function test_the_earnings_page_shows_balances_history_and_the_chart(): void
    {
        $this->paidJob();
        $this->paidJob(1000, daysAgo: 0);

        $this->actingAs($this->provider->user)->get(route('provider.earnings.index'))
            ->assertOk()
            ->assertSee('৳1,800')
            ->assertSee('৳900')
            ->assertSee('Earned per month')
            ->assertSee('On hold');
        $this->actingAs($this->provider->user)->get(route('provider.dashboard'))->assertSee(route('provider.earnings.index'));
        $this->actingAs($this->admin)->get(route('admin.payout-requests.index'))->assertOk();
        $this->actingAs($this->customer)->get(route('provider.earnings.index'))->assertForbidden();

        $monthly = app(ProviderEarningsService::class)->monthly($this->provider);
        $this->assertCount(6, $monthly);
        $this->assertSame(2700.0, array_sum(array_column($monthly, 'value')));
    }
}
