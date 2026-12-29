<?php

namespace Tests\Unit;

use App\Enums\DisputeResolutionAction;
use App\Enums\DisputeStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Exceptions\DisputeNotAllowed;
use App\Models\Booking;
use App\Models\Dispute;
use App\Models\Notification;
use App\Models\Payment;
use App\Models\Service;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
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

        $service = Service::factory()->create();
        $this->customer = User::factory()->customer()->create();
        $profile = $this->makeProvider('Dispute Pro', 23.7465, 90.3760, 8, [[$service, 1000]]);
        $profile->update(['is_online' => true]);
        $this->providerUser = $profile->user;
        $this->admin = User::factory()->admin()->create();

        $this->booking = Booking::factory()->completed(confirmed: true)->create([
            'customer_id' => $this->customer->id,
            'provider_profile_id' => $profile->id,
            'agreed_price' => 1000,
        ]);
    }

    public function test_opening_a_dispute_freezes_payout_notifies_both_parties_and_blocks_duplicates(): void
    {
        $payment = Payment::initiate($this->booking, PaymentMethod::Online, 'test');
        $payment->markPaid('GW-REF-1');

        $this->assertFalse($this->booking->isPayoutFrozen());
        $this->assertFalse($payment->fresh()->isPayoutFrozen());

        $dispute = Dispute::submit($this->booking, $this->customer, 'The AC started leaking water again two hours later.');

        $this->assertSame(DisputeStatus::Open, $dispute->status);
        $this->assertTrue($this->booking->fresh()->isPayoutFrozen());
        $this->assertTrue($payment->fresh()->isPayoutFrozen());

        $this->assertTrue(Notification::where('user_id', $this->customer->id)->where('event_type', 'dispute.opened')->exists());
        $this->assertTrue(Notification::where('user_id', $this->providerUser->id)->where('event_type', 'dispute.opened')->exists());

        // Rule: one open dispute per booking
        $this->expectException(DisputeNotAllowed::class);
        Dispute::submit($this->booking, $this->providerUser, 'Trying to open a second concurrent dispute.');
    }

    public function test_dispute_cannot_be_opened_more_than_seven_days_after_booking(): void
    {
        $this->booking->forceFill(['completed_at' => now()->subDays(8)])->save();

        $this->assertFalse($this->booking->fresh()->isWithinDisputeWindow());

        $this->expectException(DisputeNotAllowed::class);
        Dispute::submit($this->booking->fresh(), $this->customer, 'Complaint submitted after the 7-day window.');
    }

    public function test_under_review_and_partial_refund_resolution_unfreeze_payout_and_reverse_commission_proportionally(): void
    {
        $payment = Payment::initiate($this->booking, PaymentMethod::Online, 'test');
        $payment->markPaid('GW-REF-2');

        $dispute = Dispute::submit($this->booking, $this->customer, 'Work was only half completed as agreed.');

        $dispute->markUnderReview($this->admin);
        $this->assertSame(DisputeStatus::UnderReview, $dispute->fresh()->status);
        $this->assertTrue($this->booking->fresh()->isPayoutFrozen());
        $this->assertTrue(Notification::where('user_id', $this->providerUser->id)->where('event_type', 'dispute.under_review')->exists());

        $resolved = $dispute->resolve(
            $this->admin,
            DisputeResolutionAction::PartialRefund,
            'Issuing a 50% partial refund after inspecting photos.',
            400.0,
        );

        $this->assertSame(DisputeStatus::Resolved, $resolved->status);
        $this->assertSame(DisputeResolutionAction::PartialRefund, $resolved->resolution_action);
        $this->assertEquals(400.0, (float) $resolved->refund_amount);
        $this->assertFalse($this->booking->fresh()->isPayoutFrozen());

        $refund = $resolved->refunds()->firstOrFail();
        $this->assertEquals(400.0, (float) $refund->amount);
        // 10% commission on 400 = 40
        $this->assertEquals(40.0, (float) $refund->commission_reversal);
        // Only part went back, so the payment stays Paid.
        $this->assertSame(PaymentStatus::Paid, $payment->fresh()->status);
        $this->assertSame(600.0, $payment->fresh()->refundableAmount());

        $this->assertTrue(Notification::where('user_id', $this->customer->id)->where('event_type', 'dispute.resolved')->exists());
        $this->assertTrue(Notification::where('user_id', $this->providerUser->id)->where('event_type', 'dispute.resolved')->exists());

        // Cannot resolve an already closed dispute
        $this->expectException(DisputeNotAllowed::class);
        $resolved->resolve($this->admin, DisputeResolutionAction::Rejected, 'Second attempt to close.');
    }

    public function test_suspension_resolution_suspends_target_user_and_takes_provider_offline(): void
    {
        $dispute = Dispute::submit($this->booking, $this->customer, 'Provider damaged property and behaved unprofessionally.');

        $dispute->resolve(
            $this->admin,
            DisputeResolutionAction::Suspension,
            'Verified photo evidence of damage; 5-day suspension applied.',
            targetUser: $this->providerUser,
            suspensionDays: 5,
        );

        $this->providerUser->refresh();
        $this->assertTrue($this->providerUser->isSuspended());
        $this->assertFalse($this->providerUser->providerProfile->fresh()->is_online);
        $this->assertDatabaseHas('moderation_actions', [
            'user_id' => $this->providerUser->id,
            'admin_id' => $this->admin->id,
            'action' => 'suspend',
        ]);
    }

    public function test_a_dispute_waits_for_the_job_and_each_side_gets_one(): void
    {
        $upcoming = Booking::factory()->at(now()->addDays(2)->toImmutable())->create([
            'customer_id' => $this->customer->id,
            'provider_profile_id' => $this->booking->provider_profile_id,
        ]);
        $this->assertFalse($upcoming->canRaiseDisputeBy($this->customer));

        Dispute::submit($this->booking, $this->customer, 'The work was not finished.')
            ->resolve($this->admin, DisputeResolutionAction::Rejected, 'The photos show it was finished.');

        $booking = $this->booking->fresh();
        $this->assertFalse($booking->canRaiseDisputeBy($this->customer));
        $this->assertTrue($booking->canRaiseDisputeBy($this->providerUser));
    }
}
