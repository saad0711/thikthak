<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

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

    protected function casts(): array
    {
        return ['reviewed_at' => 'datetime'];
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

    public function approve(User $admin): void
    {
        abort_unless($this->isPending(), 422, 'This verification request has already been reviewed.');

        $this->update(['status' => self::APPROVED, 'reviewed_by' => $admin->id, 'reviewed_at' => now()]);
        $this->providerProfile()->update(['verified_at' => now()]);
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
    }
}
