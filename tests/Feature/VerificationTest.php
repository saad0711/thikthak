<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\VerificationRequest;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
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

    private function submit(User $provider, array $overrides = [])
    {
        return $this->actingAs($provider)->post(route('provider.verification.store'), [...$this->nidUpload(), ...$overrides]);
    }

    public function test_an_nid_verified_on_one_account_cannot_be_submitted_on_another(): void
    {
        Storage::fake('local');
        $first = User::factory()->provider()->create();
        $second = User::factory()->provider()->create();
        $admin = User::factory()->admin()->create();

        $this->submit($first, ['nid_number' => '1234567890123']);
        $this->actingAs($admin)->post(route('admin.verifications.approve', VerificationRequest::sole()));

        // The 17-digit form is the birth year plus the same 13 digits.
        foreach (['1234567890123', '19901234567890123'] as $number) {
            $this->submit($second, ['nid_number' => $number])
                ->assertSessionHasErrors(['nid_number' => 'This NID is already verified on another account.']);
        }
        $this->assertSame(1, VerificationRequest::count());

        $this->submit($second, ['nid_number' => '9876543210'])->assertSessionHasNoErrors();
    }

    public function test_two_pending_requests_with_one_nid_cannot_both_be_approved(): void
    {
        Storage::fake('local');
        $first = User::factory()->provider()->create();
        $second = User::factory()->provider()->create();
        $admin = User::factory()->admin()->create();
        $this->submit($first);
        $this->submit($second);
        [$one, $two] = VerificationRequest::orderBy('id')->get()->all();

        $this->actingAs($admin)->post(route('admin.verifications.approve', $one))->assertSessionHasNoErrors();
        $this->actingAs($admin)->get(route('admin.verifications.show', $two))->assertSee('already verified on another account');
        $this->actingAs($admin)->post(route('admin.verifications.approve', $two))->assertSessionHasErrors('verification');

        $this->assertSame('pending', $two->fresh()->status);
        $this->assertNull($second->providerProfile->fresh()->verified_at);
    }

    public function test_nid_photos_up_to_five_megabytes_are_accepted(): void
    {
        Storage::fake('local');
        $provider = User::factory()->provider()->create();
        $photo = fn (int $kb) => UploadedFile::fake()->image('nid.jpg')->size($kb);

        $this->submit($provider, ['nid_front' => $photo(5121)])->assertSessionHasErrors('nid_front');
        $this->submit($provider, ['nid_front' => $photo(5120), 'nid_back' => $photo(3000), 'extra_document' => $photo(4000)])
            ->assertSessionHasNoErrors();
        $this->assertSame(1, VerificationRequest::count());
    }

    public function test_nid_numbers_are_encrypted_in_the_database(): void
    {
        Storage::fake('local');
        $this->submit(User::factory()->provider()->create());

        $row = (array) DB::table('verification_requests')->first();
        $this->assertStringNotContainsString('1234567890', implode('|', $row));

        $request = VerificationRequest::sole();
        $this->assertSame('1234567890', $request->nid_number);
        $this->assertArrayNotHasKey('nid_number', $request->toArray());
    }

    public function test_the_migration_encrypts_nid_numbers_already_saved(): void
    {
        $migration = require database_path('migrations/2026_12_27_100300_encrypt_nid_numbers_in_verification_requests_table.php');
        $migration->down();
        DB::table('verification_requests')->insert([
            'provider_profile_id' => User::factory()->provider()->create()->providerProfile->id,
            'nid_number' => '1234567890', 'nid_front_path' => 'a.jpg', 'nid_back_path' => 'b.jpg', 'status' => 'approved',
        ]);

        $migration->up();
        $this->assertNotSame('1234567890', DB::table('verification_requests')->value('nid_number'));
        $this->assertSame('1234567890', VerificationRequest::sole()->nid_number);
        $this->assertTrue(VerificationRequest::nidIsTaken('1234567890', 0));

        $migration->down();
        $this->assertSame('1234567890', DB::table('verification_requests')->value('nid_number'));
        $migration->up();
    }
}
