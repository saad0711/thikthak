<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class PayoutRequest extends Model
{
    public const STATUS_DRAFT = 'draft';
    public const STATUS_PENDING = 'pending';
    public const STATUS_APPROVED = 'approved';
    public const STATUS_REJECTED = 'rejected';
    public const STATUS_PAID = 'paid';

    protected $fillable = [
        'provider_profile_id', 'amount', 'bkash_number', 'status',
        'requested_at', 'processed_at', 'rejection_reason',
    ];

    protected $casts = [
        'amount' => 'decimal:2',
        'requested_at' => 'datetime',
        'processed_at' => 'datetime',
    ];

    public function providerProfile(): BelongsTo
    {
        return $this->belongsTo(ProviderProfile::class);
    }

    // Class-diagram operation: submit(). Used immediately after the draft is created.
    public function submit(): void
    {
        if ($this->status !== self::STATUS_DRAFT) {
            throw new RuntimeException('Only a draft payout request can be submitted.');
        }

        $this->forceFill([
            'status' => self::STATUS_PENDING,
            'requested_at' => now(),
        ])->save();
    }

    // Class-diagram operation: approve(). Only an administrator should call this.
    public function approve(): void
    {
        DB::transaction(function () {
            $request = static::query()->whereKey($this->id)->lockForUpdate()->firstOrFail();
            if ($request->status !== self::STATUS_PENDING) {
                throw new RuntimeException('Only a pending payout request can be approved.');
            }

            $request->forceFill([
                'status' => self::STATUS_APPROVED,
                'processed_at' => now(),
            ])->save();
        });

        $this->refresh();
    }

    // Class-diagram operation: reject(reason). Reserved balance is returned exactly once.
    public function reject(string $reason): void
    {
        DB::transaction(function () use ($reason) {
            $request = static::query()->whereKey($this->id)->lockForUpdate()->firstOrFail();
            if (! in_array($request->status, [self::STATUS_PENDING, self::STATUS_APPROVED], true)) {
                throw new RuntimeException('This payout request can no longer be rejected.');
            }

            $profile = ProviderProfile::query()
                ->whereKey($request->provider_profile_id)
                ->lockForUpdate()
                ->firstOrFail();

            $profile->available_balance = round((float) $profile->available_balance + (float) $request->amount, 2);
            $profile->save();

            $request->forceFill([
                'status' => self::STATUS_REJECTED,
                'rejection_reason' => $reason,
                'processed_at' => now(),
            ])->save();
        });

        $this->refresh();
    }

    // Class-diagram operation: markPaid(). This records an external bKash payment as completed.
    public function markPaid(): void
    {
        DB::transaction(function () {
            $request = static::query()->whereKey($this->id)->lockForUpdate()->firstOrFail();
            if ($request->status !== self::STATUS_APPROVED) {
                throw new RuntimeException('Only an approved payout request can be marked as paid.');
            }

            $request->forceFill([
                'status' => self::STATUS_PAID,
                'processed_at' => now(),
            ])->save();
        });

        $this->refresh();
    }
}
