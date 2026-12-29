<?php

namespace Tests\Feature\Admin;

use App\Enums\BookingStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Models\Booking;
use App\Models\Payment;
use App\Models\ProviderProfile;
use App\Models\Service;
use App\Models\ServiceCategory;
use App\Models\ServiceRequest;
use App\Models\User;
use App\Services\PlatformAnalytics;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\MakesProviders;
use Tests\TestCase;

/**
 * F20 Admin Analytics. The clock is fixed at Friday 11 December 2026, 12:00.
 */
class AnalyticsTest extends TestCase
{
    use MakesProviders, RefreshDatabase;

    private User $admin;

    private Service $plumbing;

    private Service $electrical;

    private ProviderProfile $plumber;

    private ProviderProfile $electrician;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(CarbonImmutable::parse('2026-12-11 12:00'));
        $this->admin = User::factory()->admin()->create();

        $this->plumbing = Service::factory()->for(ServiceCategory::factory()->create(['name' => 'Plumbing']), 'category')->create();
        $this->electrical = Service::factory()->for(ServiceCategory::factory()->create(['name' => 'Electrical']), 'category')->create();
        $this->plumber = $this->makeProvider('The Plumber', 23.8069, 90.3687, 10, [[$this->plumbing, 1000]]);
        $this->electrician = $this->makeProvider('The Electrician', 23.7465, 90.3760, 10, [[$this->electrical, 500]]);
    }

    /**
     * A booking created on $day; Completed ones are paid that day.
     */
    private function booking(ProviderProfile $provider, Service $service, string $day, BookingStatus $status, float $price): Booking
    {
        $request = ServiceRequest::factory()->create(['service_id' => $service->id]);
        $booking = Booking::factory()->for($request)->for($provider, 'providerProfile')
            ->at(CarbonImmutable::parse($day.' 10:00'))
            ->create(['agreed_price' => $price, 'status' => $status, 'created_at' => CarbonImmutable::parse($day.' 09:00')]);

        if ($status === BookingStatus::Completed) {
            $payment = new Payment;
            $payment->booking()->associate($booking);
            $payment->customer_id = $booking->customer_id;
            $payment->provider_profile_id = $provider->id;
            $payment->method = PaymentMethod::Cash;
            $payment->status = PaymentStatus::Paid;
            $payment->amount = $price;
            $payment->commission_rate = 10;
            $payment->commission = $price / 10;
            $payment->transaction_reference = 'TTTEST'.$booking->id;
            $payment->settled_at = CarbonImmutable::parse($day.' 12:00');
            $payment->save();
        }

        return $booking;
    }

    public function test_the_report_counts_bookings_money_providers_categories_and_cancellations(): void
    {
        $this->booking($this->plumber, $this->plumbing, '2026-12-01', BookingStatus::Completed, 1000);
        $this->booking($this->plumber, $this->plumbing, '2026-12-02', BookingStatus::Completed, 1000);
        $this->booking($this->plumber, $this->plumbing, '2026-12-03', BookingStatus::Cancelled, 1000);
        $this->booking($this->electrician, $this->electrical, '2026-12-03', BookingStatus::Completed, 500);
        // Outside the range: ignored.
        $this->booking($this->electrician, $this->electrical, '2026-11-01', BookingStatus::Completed, 500);

        $report = app(PlatformAnalytics::class)->report(CarbonImmutable::parse('2026-12-01'), CarbonImmutable::parse('2026-12-10'));

        $this->assertSame(4, $report['bookings']);
        $this->assertSame(1, $report['cancelled']);
        $this->assertSame(25.0, $report['cancellation_rate']);
        $this->assertSame(2500.0, $report['volume']);
        $this->assertSame(250.0, $report['commission']);
        $this->assertSame(3, $report['payments']);
        $this->assertSame(2, $report['active_providers']);
        $this->assertSame([['name' => 'Plumbing', 'bookings' => 2], ['name' => 'Electrical', 'bookings' => 1]], $report['top_categories']->all());

        $this->assertCount(10, $report['daily']);
        $this->assertSame(['2026-12-03', 2, 500.0], [$report['daily'][2]['date']->toDateString(), $report['daily'][2]['bookings'], $report['daily'][2]['volume']]);
    }

    public function test_refunded_payments_leave_the_volume_and_commission(): void
    {
        $booking = $this->booking($this->plumber, $this->plumbing, '2026-12-05', BookingStatus::Completed, 1000);
        $booking->payments()->first()->forceFill(['status' => PaymentStatus::Refunded])->save();

        $report = app(PlatformAnalytics::class)->report(CarbonImmutable::parse('2026-12-01'), CarbonImmutable::parse('2026-12-10'));

        $this->assertSame(0.0, $report['volume']);
        $this->assertSame(0.0, $report['commission']);
    }

    public function test_the_dashboard_shows_the_last_30_days_by_default_and_follows_the_date_filter(): void
    {
        $this->booking($this->plumber, $this->plumbing, '2026-12-08', BookingStatus::Completed, 1000);
        $this->booking($this->electrician, $this->electrical, '2026-11-20', BookingStatus::Completed, 500);

        $this->actingAs($this->admin)->get(route('admin.analytics'))
            ->assertOk()
            ->assertSee('12 Nov 2026 – 11 Dec 2026')
            ->assertSee('Transaction volume')
            ->assertSee('৳1,500')
            ->assertSee('Commission revenue')
            ->assertSee('৳150')
            ->assertSee('Plumbing')
            ->assertSee('Bookings per day');

        $this->actingAs($this->admin)->get(route('admin.analytics', ['from' => '2026-12-05', 'to' => '2026-12-11']))
            ->assertOk()
            ->assertSee('5 Dec 2026 – 11 Dec 2026')
            ->assertSee('৳1,000')
            ->assertDontSee('৳1,500');
    }

    public function test_the_date_range_is_validated(): void
    {
        $this->actingAs($this->admin)->get(route('admin.analytics', ['from' => '2026-12-10', 'to' => '2026-12-01']))
            ->assertRedirect(route('admin.analytics'))->assertSessionHasErrors('from');

        $this->actingAs($this->admin)->get(route('admin.analytics', ['from' => '2024-01-01', 'to' => '2026-12-01']))
            ->assertSessionHasErrors(['from' => 'Pick a range of at most a year.']);

        $this->actingAs($this->admin)->get(route('admin.analytics', ['to' => '2027-01-01']))
            ->assertSessionHasErrors('to');
    }

    public function test_only_admins_can_see_analytics(): void
    {
        $this->get(route('admin.analytics'))->assertRedirect(route('login'));
        $this->actingAs(User::factory()->customer()->create())->get(route('admin.analytics'))->assertForbidden();
        $this->actingAs($this->plumber->user)->get(route('admin.analytics'))->assertForbidden();
    }
}
