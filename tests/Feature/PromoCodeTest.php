<?php

namespace Tests\Feature;

use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Enums\ServiceRequestMode;
use App\Enums\ServiceRequestStatus;
use App\Models\Booking;
use App\Models\Payment;
use App\Models\PromoCode;
use App\Models\ProviderProfile;
use App\Models\Service;
use App\Models\ServiceCategory;
use App\Models\ServiceRequest;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\MakesProviders;
use Tests\TestCase;

/**
 * F9 Promo Codes & Discounts. The clock is fixed at 5 December 2026, 08:00.
 * Each booking is a finished ৳900 plumbing job, so checkout is open.
 */
class PromoCodeTest extends TestCase
{
    use MakesProviders, RefreshDatabase;

    private ServiceCategory $plumbing;

    private Service $service;

    private ProviderProfile $provider;

    private User $customer;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        $this->travelTo(CarbonImmutable::parse('2026-12-05 08:00'));

        $this->plumbing = ServiceCategory::factory()->create(['name' => 'Plumbing']);
        $this->service = Service::factory()->for($this->plumbing, 'category')->create(['name' => 'Pipe leak repair']);
        $this->provider = $this->makeProvider('Mirpur Plumber', 23.8069, 90.3687, 10, [[$this->service, 900]]);
        $this->customer = User::factory()->customer()->create();
    }

    private function finishedBooking(?User $customer = null, float $price = 900): Booking
    {
        $customer ??= $this->customer;

        $request = ServiceRequest::factory()->for($customer, 'customer')->create([
            'service_id' => $this->service->id,
            'status' => ServiceRequestStatus::Completed,
            'request_mode' => ServiceRequestMode::Direct,
        ]);

        return Booking::factory()->for($request)->for($this->provider, 'providerProfile')->completed()
            ->create(['agreed_price' => $price, 'customer_id' => $customer->id]);
    }

    private function promo(array $attributes = []): PromoCode
    {
        return PromoCode::create([
            'code' => 'EID20',
            'discount_type' => PromoCode::PERCENTAGE,
            'discount_value' => 20,
            'min_order_amount' => 0,
            'starts_at' => now()->subDay(),
            'expires_at' => now()->addWeek(),
            'is_active' => true,
            ...$attributes,
        ]);
    }

    private function apply(Booking $booking, string $code = 'EID20', ?User $as = null)
    {
        return $this->actingAs($as ?? $booking->customer)->post(route('bookings.promo.store', $booking), ['code' => $code]);
    }

    // ---------- Admin ----------

    public function test_the_admin_creates_edits_and_switches_off_a_promo_code(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->post(route('admin.promos.store'), [
            'code' => ' eid20 ',
            'discount_type' => 'percentage',
            'discount_value' => 20,
            'min_order_amount' => 500,
            'max_discount' => 150,
            'starts_at' => '2026-12-01T00:00',
            'expires_at' => '2026-12-31T23:59',
            'service_category_id' => $this->plumbing->id,
            'total_usage_limit' => 100,
            'per_user_usage_limit' => 1,
            'is_active' => 1,
        ])->assertRedirect(route('admin.promos.index'));

        $promo = PromoCode::sole();
        $this->assertSame('EID20', $promo->code);

        $this->actingAs($admin)->get(route('admin.promos.edit', $promo))->assertOk()->assertSee('value="EID20"', false);
        $this->actingAs($admin)->put(route('admin.promos.update', $promo), [
            ...$promo->only(['code', 'discount_type', 'min_order_amount', 'max_discount', 'service_category_id', 'total_usage_limit', 'per_user_usage_limit']),
            'discount_value' => 25,
            'starts_at' => '2026-12-01T00:00',
            'expires_at' => '2026-12-31T23:59',
            'is_active' => 1,
        ])->assertSessionHasNoErrors();
        $this->assertSame('25.00', $promo->fresh()->discount_value);

        $this->actingAs($admin)->patch(route('admin.promos.toggle', $promo));
        $this->assertFalse($promo->fresh()->is_active);

        $this->actingAs($admin)->get(route('admin.promos.index'))->assertSee('EID20')->assertSee('Off');
    }

    public function test_promo_code_input_is_validated(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->post(route('admin.promos.store'), [
            'code' => 'BAD CODE!',
            'discount_type' => 'percentage',
            'discount_value' => 101,
            'min_order_amount' => -1,
            'starts_at' => '2026-12-10T00:00',
            'expires_at' => '2026-12-09T00:00',
        ])->assertSessionHasErrors(['code', 'discount_value', 'min_order_amount', 'expires_at']);

        $this->promo();
        $this->actingAs($admin)->post(route('admin.promos.store'), [
            'code' => 'eid20', 'discount_type' => 'fixed', 'discount_value' => 100, 'min_order_amount' => 0,
            'starts_at' => '2026-12-01T00:00', 'expires_at' => '2026-12-31T00:00',
        ])->assertSessionHasErrors('code');

        $this->assertSame(1, PromoCode::count());
    }

    public function test_only_admins_manage_promo_codes(): void
    {
        $this->actingAs($this->customer)->get(route('admin.promos.index'))->assertForbidden();
        $this->actingAs($this->provider->user)->post(route('admin.promos.store'), [])->assertForbidden();
    }

    // ---------- Applying a code at checkout ----------

    public function test_the_customer_applies_a_code_at_checkout_and_pays_the_discounted_amount(): void
    {
        $booking = $this->finishedBooking();
        $promo = $this->promo();

        $this->actingAs($this->customer)->get(route('bookings.show', $booking))->assertSee('Promo code');

        $this->apply($booking, 'eid20')
            ->assertRedirect(route('bookings.show', $booking))
            ->assertSessionHas('status', 'Promo code EID20 applied: ৳180 off. You now pay ৳720.');

        $booking->refresh();
        $this->assertSame('180.00', $booking->discount);
        $this->assertSame(720.0, $booking->payable());
        $this->assertDatabaseHas('promo_redemptions', ['promo_code_id' => $promo->id, 'booking_id' => $booking->id, 'user_id' => $this->customer->id]);

        $this->actingAs($this->customer)->post(route('payments.store', $booking), ['method' => 'online']);
        $this->assertSame('720.00', Payment::sole()->amount);
    }

    public function test_the_discount_is_capped_and_never_exceeds_the_order_total(): void
    {
        $booking = $this->finishedBooking(price: 900);

        $capped = $this->promo(['code' => 'HALF', 'discount_value' => 50, 'max_discount' => 100]);
        $this->assertSame(100.0, $capped->discountFor($booking));

        // Boundary: a fixed discount bigger than the price takes it to zero, not below.
        $huge = $this->promo(['code' => 'HUGE', 'discount_type' => PromoCode::FIXED, 'discount_value' => 5000]);
        $this->assertSame(900.0, $huge->discountFor($booking));

        $this->apply($booking, 'HUGE');
        $this->assertSame(0.0, $booking->fresh()->payable());
    }

    public function test_each_rule_gives_its_own_reason(): void
    {
        $cases = [
            ['OFF', ['is_active' => false], 'This promo code is not active.'],
            ['SOON', ['starts_at' => now()->addDay()], 'This promo code can be used from 6 Dec 2026, 8:00 am.'],
            ['OLD', ['starts_at' => now()->subMonth(), 'expires_at' => now()->subDay()], 'This promo code expired on 4 Dec 2026.'],
            ['BIG', ['min_order_amount' => 901], 'This promo code needs a booking of at least ৳901.'],
            ['AC', ['service_category_id' => ServiceCategory::factory()->create(['name' => 'AC repair'])->id], 'This promo code only works for AC repair services.'],
        ];

        foreach ($cases as [$code, $attributes, $reason]) {
            $booking = $this->finishedBooking();
            $this->promo(['code' => $code, ...$attributes]);

            $this->apply($booking, $code)->assertSessionHasErrors(['code' => $reason]);
            $this->assertSame(0.0, (float) $booking->fresh()->discount, $code);
        }

        $this->apply($this->finishedBooking(), 'NOPE')->assertSessionHasErrors(['code' => 'There is no promo code NOPE.']);
    }

    public function test_the_minimum_spend_is_inclusive(): void
    {
        $this->promo(['min_order_amount' => 900]);

        $this->apply($this->finishedBooking(price: 900))->assertSessionHasNoErrors();
    }

    public function test_usage_limits_are_tracked_per_code_and_per_customer(): void
    {
        $this->promo(['total_usage_limit' => 2, 'per_user_usage_limit' => 1]);
        $other = User::factory()->customer()->create();
        $third = User::factory()->customer()->create();

        $this->apply($this->finishedBooking())->assertSessionHasNoErrors();
        $this->apply($this->finishedBooking())
            ->assertSessionHasErrors(['code' => 'You have already used this promo code the maximum number of times.']);

        $this->apply($this->finishedBooking($other))->assertSessionHasNoErrors();
        $this->apply($this->finishedBooking($third))
            ->assertSessionHasErrors(['code' => 'This promo code has reached its usage limit.']);

        $this->assertDatabaseCount('promo_redemptions', 2);
    }

    public function test_a_code_is_applied_only_at_checkout_and_only_once_per_booking(): void
    {
        $this->promo();
        $this->promo(['code' => 'SECOND']);

        $notDone = Booking::factory()->for($this->provider, 'providerProfile')->create(['customer_id' => $this->customer->id]);
        $this->apply($notDone)->assertSessionHasErrors(['code' => 'A promo code can no longer be applied to this booking.']);

        $booking = $this->finishedBooking();
        $this->apply($booking)->assertSessionHasNoErrors();
        $this->apply($booking, 'SECOND')->assertSessionHasErrors('code');
        $this->assertSame('180.00', $booking->fresh()->discount);

        // Once a payment has started, its amount is fixed.
        $paying = $this->finishedBooking();
        Payment::initiate($paying, PaymentMethod::Cash);
        $this->apply($paying)->assertSessionHasErrors('code');
    }

    public function test_only_the_bookings_customer_can_apply_a_code(): void
    {
        $this->promo();
        $booking = $this->finishedBooking();

        $this->apply($booking, as: User::factory()->customer()->create())->assertForbidden();
        $this->apply($booking, as: $this->provider->user)->assertForbidden();
        $this->assertSame(0.0, (float) $booking->fresh()->discount);
    }

    public function test_editing_a_code_keeps_its_category_when_that_category_is_switched_off(): void
    {
        $admin = User::factory()->admin()->create();
        $promo = $this->promo(['service_category_id' => $this->plumbing->id]);
        $this->plumbing->update(['is_active' => false]);
        ServiceCategory::factory()->create(['name' => 'Old category', 'is_active' => false]);

        // The form still offers and selects the code's own category, but no other inactive one.
        $html = $this->actingAs($admin)->get(route('admin.promos.edit', $promo))->assertOk()
            ->assertSee('Plumbing (switched off)')->assertDontSee('Old category')->getContent();
        $this->assertMatchesRegularExpression('/<option value="'.$this->plumbing->id.'"\s+selected/', $html);

        $this->actingAs($admin)->get(route('admin.promos.create'))->assertOk()->assertDontSee('Plumbing');
    }

    public function test_a_code_that_covers_the_whole_price_marks_the_booking_as_paid(): void
    {
        $booking = $this->finishedBooking();
        $this->promo(['code' => 'FREE', 'discount_value' => 100]);

        $this->apply($booking, 'FREE')->assertRedirect(route('bookings.show', $booking))
            ->assertSessionHas('status', 'Promo code FREE applied: ৳900 off. There is nothing left to pay, so this booking is marked as paid.');

        $payment = Payment::sole();
        $this->assertSame(PaymentStatus::Paid, $payment->status);
        $this->assertSame(PaymentMethod::PromoCode, $payment->method);
        $this->assertSame('0.00', $payment->amount);
        $this->assertSame('0.00', $payment->commission);
        Storage::disk('local')->assertExists($payment->receipt_path);
        $this->assertTrue($booking->fresh()->settledPayment()->is($payment));

        $this->actingAs($this->customer)->get(route('bookings.show', $booking))->assertOk()
            ->assertSee('Covered by a promo code')->assertDontSee('Pay ৳0');

        // There is no money to give back.
        $this->actingAs(User::factory()->admin()->create())
            ->post(route('admin.payments.refund', $payment), ['reason' => 'Customer asked'])->assertForbidden();
    }

    public function test_a_booking_discounted_to_zero_earlier_is_settled_without_a_gateway(): void
    {
        $booking = $this->finishedBooking();
        $booking->update(['discount' => 900]);

        $this->actingAs($this->customer)->post(route('payments.store', $booking), ['method' => 'online'])
            ->assertRedirect(route('bookings.show', $booking));
        $this->assertSame(PaymentStatus::Paid, Payment::sole()->status);
    }

    public function test_a_customer_cannot_choose_promo_code_as_the_payment_method(): void
    {
        $booking = $this->finishedBooking();

        $this->actingAs($this->customer)->post(route('payments.store', $booking), ['method' => 'promo_code'])
            ->assertSessionHasErrors('method');
        $this->assertDatabaseCount('payments', 0);
    }
}
