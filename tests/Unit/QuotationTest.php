<?php

namespace Tests\Unit;

use App\Enums\BookingStatus;
use App\Enums\QuotationStatus;
use App\Enums\QuoteItemType;
use App\Enums\ServiceRequestStatus;
use App\Models\ProviderProfile;
use App\Models\Quotation;
use App\Models\Service;
use App\Models\ServiceCategory;
use App\Models\ServiceRequest;
use App\Models\User;
use DomainException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class QuotationTest extends TestCase
{
    use RefreshDatabase;

    private Service $service;

    protected function setUp(): void
    {
        parent::setUp();

        $category = ServiceCategory::factory()->create(['is_active' => true]);
        $this->service = Service::factory()->for($category, 'category')->create(['is_active' => true]);
    }

    public function test_quotation_total_is_derived_from_item_subtotals(): void
    {
        $provider = $this->verifiedProvider();
        $request = $this->openRequest();

        $quote = Quotation::submit($request, $provider, [
            'duration_hours' => 3,
            'valid_until' => today()->addDays(5)->toDateString(),
            'notes' => 'Includes testing',
        ], [
            ['type' => QuoteItemType::Labour->value, 'description' => 'Tech labour', 'quantity' => 2, 'unit_price' => 500],
            ['type' => QuoteItemType::Materials->value, 'description' => 'Copper pipe', 'quantity' => 1.5, 'unit_price' => 400],
            ['type' => QuoteItemType::Other->value, 'description' => 'Transport', 'quantity' => 1, 'unit_price' => 150],
        ]);

        // 2*500 + 1.5*400 + 1*150 = 1000 + 600 + 150 = 1750
        $this->assertEquals(1750.0, $quote->total());
        $this->assertSame('৳1,750', $quote->totalLabel());
        $this->assertSame(ServiceRequestStatus::Quoted, $request->fresh()->status);
    }

    public function test_accepting_quotation_creates_booking_and_rejects_other_pending_quotes(): void
    {
        $providerA = $this->verifiedProvider();
        $providerB = $this->verifiedProvider();
        $request = $this->openRequest();

        $quoteA = Quotation::submit($request, $providerA, [
            'duration_hours' => 2,
            'valid_until' => today()->addDays(5)->toDateString(),
        ], [
            ['type' => QuoteItemType::Labour->value, 'description' => 'Repair work', 'quantity' => 1, 'unit_price' => 1200],
        ]);

        $quoteB = Quotation::submit($request->fresh(), $providerB, [
            'duration_hours' => 2,
            'valid_until' => today()->addDays(5)->toDateString(),
        ], [
            ['type' => QuoteItemType::Labour->value, 'description' => 'Repair work', 'quantity' => 1, 'unit_price' => 1500],
        ]);

        $booking = $quoteA->accept();

        $this->assertSame(QuotationStatus::Accepted, $quoteA->fresh()->status);
        $this->assertSame(QuotationStatus::Rejected, $quoteB->fresh()->status);
        $this->assertSame(ServiceRequestStatus::Assigned, $request->fresh()->status);

        $this->assertSame($quoteA->id, $booking->quotation_id);
        $this->assertSame($request->id, $booking->service_request_id);
        $this->assertSame($request->customer_id, $booking->customer_id);
        $this->assertSame($providerA->id, $booking->provider_profile_id);
        $this->assertEquals(1200.0, $booking->payable());
        $this->assertSame(BookingStatus::Confirmed, $booking->status);
    }

    public function test_expired_quotation_cannot_be_accepted(): void
    {
        $provider = $this->verifiedProvider();
        $request = $this->openRequest();

        $quote = Quotation::submit($request, $provider, [
            'duration_hours' => 2,
            'valid_until' => today()->addDays(1)->toDateString(),
        ], [
            ['type' => QuoteItemType::Labour->value, 'description' => 'Work', 'quantity' => 1, 'unit_price' => 900],
        ]);

        $quote->update(['valid_until' => today()->subDay()]);

        $this->assertTrue($quote->isExpired());
        $this->assertFalse($quote->canBeAccepted());

        $this->expectException(DomainException::class);
        $quote->accept();
    }

    public function test_unverified_provider_cannot_submit_quotation(): void
    {
        $user = User::factory()->provider()->create();
        $unverified = $user->providerProfile;
        $request = $this->openRequest();

        $this->expectException(DomainException::class);
        Quotation::submit($request, $unverified, [
            'duration_hours' => 1,
            'valid_until' => today()->addDays(3)->toDateString(),
        ], [
            ['type' => QuoteItemType::Labour->value, 'description' => 'Work', 'quantity' => 1, 'unit_price' => 500],
        ]);
    }

    private function verifiedProvider(): ProviderProfile
    {
        $user = User::factory()->provider()->create();
        $profile = $user->providerProfile;
        $profile->update(['verified_at' => now()]);

        return $profile;
    }

    private function openRequest(): ServiceRequest
    {
        return ServiceRequest::factory()->create([
            'service_id' => $this->service->id,
            'deadline' => today()->addDays(5),
        ]);
    }
}
