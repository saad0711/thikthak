<?php

namespace App\Models;

use App\Enums\PaymentStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * F8: money given back on a paid payment, with the platform's commission on
 * it reversed.
 */
#[Fillable(['dispute_id', 'amount', 'commission_reversal', 'reason'])]
class Refund extends Model
{
    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'status' => 'pending',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'commission_reversal' => 'decimal:2',
            'processed_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Payment, $this> */
    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class);
    }

    /** @return BelongsTo<Dispute, $this> */
    public function dispute(): BelongsTo
    {
        return $this->belongsTo(Dispute::class);
    }

    /** @return BelongsTo<User, $this> */
    public function processor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'processed_by');
    }

    /**
     * Class diagram: process(). Records the refund, and marks the payment
     * Refunded once all of it has been given back. With a live gateway, its refund API would be called here; in
     * the sandbox the refund is only recorded.
     */
    public function process(User $admin): void
    {
        $this->status = 'processed';
        $this->processed_at = now();
        $this->processor()->associate($admin);
        $this->save();

        $payment = $this->payment;
        $payment->load('refunds');
        if ($payment->refundableAmount() <= 0) {
            $payment->status = PaymentStatus::Refunded;
            $payment->save();
        }
        $payment->generateReceipt();
    }
}
