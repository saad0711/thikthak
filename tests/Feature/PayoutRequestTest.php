<?php

namespace Tests\Feature;

use App\Models\PayoutRequest;
use App\Models\ProviderProfile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PayoutRequestTest extends TestCase
{
    use RefreshDatabase;

    private function providerProfile(float $available = 5000): ProviderProfile
    {
        $user = User::factory()->create(['role' => 'provider']);
        $profile = new ProviderProfile();
        $profile->user_id = $user->id;
        $profile->pending_balance = 0;
        $profile->available_balance = $available;
        $profile->save();
        return $profile;
    }

    public function test_provider_can_submit_payout_and_balance_is_reserved(): void
    {
        $profile = $this->providerProfile(5000);

        $payout = $profile->requestPayout(1500, '01700000000');

        $this->assertSame(PayoutRequest::STATUS_PENDING, $payout->status);
        $this->assertEquals(3500, (float) $profile->fresh()->available_balance);
    }

    public function test_admin_approval_and_paid_status_follow_the_correct_order(): void
    {
        $profile = $this->providerProfile(5000);
        $payout = $profile->requestPayout(1500, '01700000000');

        $payout->approve();
        $this->assertSame(PayoutRequest::STATUS_APPROVED, $payout->fresh()->status);

        $payout->markPaid();
        $this->assertSame(PayoutRequest::STATUS_PAID, $payout->fresh()->status);
    }

    public function test_rejected_payout_returns_reserved_amount_once(): void
    {
        $profile = $this->providerProfile(5000);
        $payout = $profile->requestPayout(1500, '01700000000');
        $payout->reject('Incorrect account details.');

        $this->assertSame(PayoutRequest::STATUS_REJECTED, $payout->fresh()->status);
        $this->assertEquals(5000, (float) $profile->fresh()->available_balance);
    }
}
