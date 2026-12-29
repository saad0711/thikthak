<?php

namespace App\Models;

use App\Services\NotificationDispatcher;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * F17: a provider's NID documents, waiting for or past an admin's review.
 *
 * The NID number is stored encrypted. nid_hash is a keyed fingerprint of it,
 * used only to find the same NID on another account.
 */
class VerificationRequest extends Model
{
    use HasFactory;

    public const PENDING = 'pending';

    public const APPROVED = 'approved';

    public const REJECTED = 'rejected';

    protected $fillable = [
        'provider_profile_id', 'nid_number', 'nid_front_path', 'nid_back_path',
        'extra_document_path', 'status', 'rejection_reason', 'reviewed_by', 'reviewed_at',
    ];

    protected $hidden = ['nid_number', 'nid_hash'];

    protected static function booted(): void
    {
        static::saving(fn (self $request) => $request->nid_hash = self::hashNid($request->nid_number));
    }

    protected function casts(): array
    {
        return ['reviewed_at' => 'datetime', 'nid_number' => 'encrypted'];
    }

    /**
     * The same number always gives the same hash, and without the app key it
     * can't be worked back. A 17-digit NID is the birth year followed by the
     * 13-digit number, so both forms of one NID match.
     */
    public static function hashNid(string $number): string
    {
        $number = strlen($number) === 17 ? substr($number, 4) : $number;

        return hash_hmac('sha256', $number, (string) config('app.key'));
    }

    /**
     * Business rule: one NID verifies one account.
     */
    public static function nidIsTaken(string $number, int $exceptProfileId): bool
    {
        return self::query()
            ->where('nid_hash', self::hashNid($number))
            ->where('provider_profile_id', '!=', $exceptProfileId)
            ->where('status', self::APPROVED)
            ->exists();
    }

    /**
     * Is this request's NID already verified on another account?
     */
    public function hasTakenNid(): bool
    {
        return self::nidIsTaken($this->nid_number, $this->provider_profile_id);
    }

    public function providerProfile(): BelongsTo
    {
        return $this->belongsTo(ProviderProfile::class);
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function isPending(): bool
    {
        return $this->status === self::PENDING;
    }

    /**
     * Call this inside a transaction: every request with the same NID is locked
     * first, so two accounts can't both be approved at the same moment.
     */
    public function approve(User $admin): void
    {
        abort_unless($this->isPending(), 422, 'This verification request has already been reviewed.');

        $sameNid = self::query()->where('nid_hash', $this->nid_hash)->lockForUpdate()->get();

        if ($sameNid->contains(fn (self $other) => $other->status === self::APPROVED && $other->provider_profile_id !== $this->provider_profile_id)) {
            throw ValidationException::withMessages(['verification' => 'This NID is already verified on another account, so it can\'t be approved.']);
        }

        $this->update(['status' => self::APPROVED, 'reviewed_by' => $admin->id, 'reviewed_at' => now()]);
        $this->providerProfile()->update(['verified_at' => now()]);
        $this->announce('approved', 'Your NID is verified. You can now send quotes, get urgent jobs and appear in search.');
    }

    public function reject(User $admin, string $reason): void
    {
        abort_unless($this->isPending(), 422, 'This verification request has already been reviewed.');

        $this->update([
            'status' => self::REJECTED,
            'rejection_reason' => $reason,
            'reviewed_by' => $admin->id,
            'reviewed_at' => now(),
        ]);
        $this->announce('rejected', "Your verification was rejected: {$reason} You can upload your documents again.");
    }

    /**
     * F11: tell the provider once the decision is saved.
     */
    private function announce(string $result, string $body): void
    {
        DB::afterCommit(fn () => app(NotificationDispatcher::class)->send(
            $this->providerProfile->user,
            'verification.'.$result,
            $body,
            route('provider.verification.show', absolute: false),
        ));
    }
}
