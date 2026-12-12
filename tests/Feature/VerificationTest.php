<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\VerificationRequest;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * F17 Provider Verification (KYC). The first two tests come from Raisa's
 * feature/raisa branch (FiveFeaturesTest); the rest cover reject and resubmit.
 */
class VerificationTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array<string, mixed>
     */
    private function nidUpload(): array
    {
        return [
            'nid_number' => '1234567890',
            'nid_front' => UploadedFile::fake()->image('front.jpg'),
            'nid_back' => UploadedFile::fake()->image('back.png'),
        ];
    }

    public function test_provider_can_submit_and_admin_can_approve_a_verification(): void
    {
        Storage::fake('local');
        $provider = User::factory()->provider()->create();
        $admin = User::factory()->admin()->create();

        $this->actingAs($provider)->post(route('provider.verification.store'), $this->nidUpload())
            ->assertRedirect(route('provider.verification.show'));

        $request = VerificationRequest::firstOrFail();
        $this->assertSame('pending', $request->status);
        Storage::disk('local')->assertExists($request->nid_front_path);

        $this->actingAs($admin)->post(route('admin.verifications.approve', $request))->assertRedirect();
        $this->assertSame('approved', $request->fresh()->status);
        $this->assertNotNull($provider->providerProfile->fresh()->verified_at);

        $this->get(route('providers.show', $provider->providerProfile))->assertSee('Verified provider');
    }

    public function test_verification_documents_are_not_available_to_another_provider(): void
    {
        Storage::fake('local');
        $provider = User::factory()->provider()->create();
        $other = User::factory()->provider()->create();
        $record = VerificationRequest::create([
            'provider_profile_id' => $provider->providerProfile->id, 'nid_number' => '1234567890',
            'nid_front_path' => 'verifications/front.jpg', 'nid_back_path' => 'verifications/back.jpg',
        ]);
        Storage::disk('local')->put($record->nid_front_path, 'fake');

        $this->actingAs($other)->get(route('verification-documents.show', [$record, 'nid_front']))->assertForbidden();
        $this->actingAs($provider)->get(route('verification-documents.show', [$record, 'nid_front']))->assertOk();
    }

    public function test_a_rejected_provider_sees_the_reason_and_can_resubmit(): void
    {
        Storage::fake('local');
        $provider = User::factory()->provider()->create();
        $admin = User::factory()->admin()->create();

        $this->actingAs($provider)->post(route('provider.verification.store'), $this->nidUpload());
        $first = VerificationRequest::firstOrFail();

        // While it is pending, a second request is refused.
        $this->actingAs($provider)->post(route('provider.verification.store'), $this->nidUpload())
            ->assertSessionHasErrors('verification');

        $this->actingAs($admin)
            ->post(route('admin.verifications.reject', $first), ['rejection_reason' => 'The NID photo is blurry.'])
            ->assertRedirect(route('admin.verifications.show', $first));
        $this->assertSame('rejected', $first->fresh()->status);
        $this->assertNull($provider->providerProfile->fresh()->verified_at);

        $this->actingAs($provider)->get(route('provider.verification.show'))
            ->assertSee('The NID photo is blurry.')
            ->assertSee('Submit for verification');

        $this->actingAs($provider)->post(route('provider.verification.store'), $this->nidUpload())
            ->assertRedirect(route('provider.verification.show'));
        $this->assertSame(2, VerificationRequest::count());
    }

    public function test_only_admins_can_review_and_a_reason_is_required_to_reject(): void
    {
        Storage::fake('local');
        $provider = User::factory()->provider()->create();
        $admin = User::factory()->admin()->create();
        $this->actingAs($provider)->post(route('provider.verification.store'), $this->nidUpload());
        $request = VerificationRequest::firstOrFail();

        $this->actingAs($provider)->post(route('admin.verifications.approve', $request))->assertForbidden();
        $this->actingAs($admin)->post(route('admin.verifications.reject', $request), ['rejection_reason' => ''])
            ->assertSessionHasErrors('rejection_reason');

        $this->assertSame('pending', $request->fresh()->status);
        $this->actingAs($admin)->get(route('admin.verifications.index'))->assertOk()->assertSee($provider->name);
    }
}
