<?php

namespace Tests\Feature;

use App\Enums\DisputeResolutionAction;
use App\Enums\DisputeStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Models\Booking;
use App\Models\Dispute;
use App\Models\Notification;
use App\Models\Payment;
use App\Models\Service;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\MakesProviders;
use Tests\TestCase;

class DisputeTest extends TestCase
{
    use MakesProviders, RefreshDatabase;

    private User $customer;
    private User $providerUser;
    private User $admin;
    private Booking $booking;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');

        $service = Service::factory()->create(['name' => 'AC repair']);
        $this->customer = User::factory()->customer()->create();
        $profile = $this->makeProvider('CoolTech Pro', 23.7465, 90.3760, 8, [[$service, 1500]]);
        $profile->update(['is_online' => true]);
        $this->providerUser = $profile->user;
        $this->admin = User::factory()->admin()->create();

        $this->booking = Booking::factory()->completed(confirmed: true)->create([
            'customer_id' => $this->customer->id,
            'provider_profile_id' => $profile->id,
            'agreed_price' => 1500,
        ]);
    }

    public function test_customer_can_raise_dispute_with_private_evidence_and_provider_sees_frozen_payout(): void
    {
        $payment = Payment::initiate($this->booking, PaymentMethod::Online, 'test');
        $payment->markPaid('TXN-F19-1');

        $file = UploadedFile::fake()->image('damage.jpg');

        $response = $this->actingAs($this->customer)->post(route('bookings.disputes.store', $this->booking), [
            'reason' => 'The technician left the outdoor unit bracket loose and leaking.',
            'evidence' => [$file],
            'evidence_description' => 'Photo of loose bracket',
        ]);

        $dispute = Dispute::sole();
        $response->assertRedirect(route('disputes.show', $dispute));
        $this->assertSame(DisputeStatus::Open, $dispute->status);
        $this->assertCount(1, $dispute->evidence);

        $evidence = $dispute->evidence->first();
        Storage::disk('local')->assertExists($evidence->file_path);

        // Both parties can view the dispute and private evidence
        $this->actingAs($this->customer)->get(route('disputes.show', $dispute))->assertOk()->assertSee('Payout Frozen');
        $this->actingAs($this->providerUser)->get(route('disputes.show', $dispute))->assertOk()->assertSee('Photo of loose bracket');
        $this->actingAs($this->providerUser)->get(route('disputes.evidence.show', [$dispute, $evidence]))->assertOk();

        // Provider earnings page displays payout frozen badge
        $this->actingAs($this->providerUser)
            ->get(route('provider.payments.index'))
            ->assertOk()
            ->assertSee('Payout frozen (dispute open)');

        // Outsider cannot view dispute or download private evidence
        $outsider = User::factory()->customer()->create();
        $this->actingAs($outsider)->get(route('disputes.show', $dispute))->assertForbidden();
        $this->actingAs($outsider)->get(route('disputes.evidence.show', [$dispute, $evidence]))->assertForbidden();
    }

    public function test_provider_can_raise_dispute_and_other_party_can_upload_counter_evidence(): void
    {
        $this->actingAs($this->providerUser)->post(route('bookings.disputes.store', $this->booking), [
            'reason' => 'Customer refused entry after arrival and disputed agreed charges.',
        ])->assertRedirect();

        $dispute = Dispute::sole();
        $this->assertSame($this->providerUser->id, $dispute->raised_by);

        $pdf = UploadedFile::fake()->create('chat-log.pdf', 120, 'application/pdf');
        $this->actingAs($this->customer)
            ->post(route('disputes.evidence.store', $dispute), [
                'file' => $pdf,
                'description' => 'Receipt screenshot',
            ])
            ->assertRedirect(route('disputes.show', $dispute));

        $this->assertCount(1, $dispute->fresh()->evidence);
        $this->assertTrue(Notification::where('user_id', $this->providerUser->id)->where('event_type', 'dispute.evidence_added')->exists());
    }

    public function test_cannot_raise_dispute_after_seven_days_or_when_one_is_already_open(): void
    {
        // Duplicate check
        Dispute::submit($this->booking, $this->customer, 'First open complaint against this booking.');

        $this->actingAs($this->providerUser)
            ->post(route('bookings.disputes.store', $this->booking), [
                'reason' => 'Second simultaneous complaint on same booking.',
            ])
            ->assertForbidden();

        // Expired 7-day window check
        $oldBooking = Booking::factory()->completed(confirmed: true)->create([
            'customer_id' => $this->customer->id,
            'provider_profile_id' => $this->booking->provider_profile_id,
        ]);
        $oldBooking->forceFill(['completed_at' => now()->subDays(9)])->save();

        $this->actingAs($this->customer)
            ->get(route('bookings.disputes.create', $oldBooking))
            ->assertForbidden();
    }

    public function test_admin_can_review_and_resolve_with_full_refund_warning_or_rejection(): void
    {
        $payment = Payment::initiate($this->booking, PaymentMethod::Online, 'test');
        $payment->markPaid('TXN-F19-2');

        $dispute = Dispute::submit($this->booking, $this->customer, 'Service failed completely on the same day.');

        // Non-admin cannot open admin dispute queue
        $this->actingAs($this->customer)->get(route('admin.disputes.index'))->assertForbidden();
        $this->actingAs($this->providerUser)->post(route('admin.disputes.review', $dispute))->assertForbidden();

        // Admin views queue and moves to Under Review
        $this->actingAs($this->admin)->get(route('admin.disputes.index'))->assertOk()->assertSee("Dispute & Complaint Resolution");
        $this->actingAs($this->admin)->post(route('admin.disputes.review', $dispute))->assertRedirect(route('admin.disputes.show', $dispute));
        $this->assertSame(DisputeStatus::UnderReview, $dispute->fresh()->status);

        // Admin resolves with Full Refund
        $this->actingAs($this->admin)->post(route('admin.disputes.resolve', $dispute), [
            'resolution_action' => DisputeResolutionAction::FullRefund->value,
            'resolution_reason' => 'Evidence confirms service did not solve the reported fault.',
        ])->assertRedirect(route('admin.disputes.show', $dispute));

        $dispute->refresh();
        $this->assertSame(DisputeStatus::Resolved, $dispute->status);
        $this->assertSame(DisputeResolutionAction::FullRefund, $dispute->resolution_action);
        $this->assertSame(PaymentStatus::Refunded, $payment->fresh()->status);
        $this->assertFalse($this->booking->fresh()->isPayoutFrozen());

        // Separate booking: test Rejection flow
        $booking2 = Booking::factory()->completed(confirmed: true)->create([
            'customer_id' => $this->customer->id,
            'provider_profile_id' => $this->booking->provider_profile_id,
        ]);
        $dispute2 = Dispute::submit($booking2, $this->customer, 'Unsubstantiated complaint without matching evidence.');

        $this->actingAs($this->admin)->post(route('admin.disputes.resolve', $dispute2), [
            'resolution_action' => DisputeResolutionAction::Rejected->value,
            'resolution_reason' => 'Job checklist and customer confirmation prove work was delivered as agreed.',
        ])->assertRedirect(route('admin.disputes.show', $dispute2));

        $this->assertSame(DisputeStatus::Rejected, $dispute2->fresh()->status);
        $this->assertFalse($booking2->fresh()->isPayoutFrozen());
        $this->assertTrue(Notification::where('user_id', $this->customer->id)->where('event_type', 'dispute.rejected')->exists());
    }
}
