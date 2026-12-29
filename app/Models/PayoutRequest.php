<?php

namespace App\Models;

use App\Enums\PayoutStatus;
use App\Exceptions\PayoutNotAllowed;
use App\Services\NotificationDispatcher;
use App\Support\Money;
use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\DB;

/**
 * F16: a provider's request to withdraw earnings to a bKash number.
 *
 * The amount leaves the available balance as soon as the request is sent, and
 * comes back if it is rejected. The admin sends the money in bKash, then marks
 * the request as paid.
 */
class PayoutRequest extends Model
{
    protected $fillable = ['amount', 'bkash_number'];

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'status' => 'draft',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'status' => PayoutStatus::class,
            'requested_at' => 'datetime',
            'processed_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<ProviderProfile, $this> */
    public function providerProfile(): BelongsTo
    {
        return $this->belongsTo(ProviderProfile::class);
    }

    public function amountLabel(): string
    {
        return Money::bdt($this->amount);
    }

    /**
     * Class diagram: submit(). Draft → Pending.
     */
    public function submit(): void
    {
        if ($this->status !== PayoutStatus::Draft) {
            throw PayoutNotAllowed::alreadyHandled();
        }

        $this->status = PayoutStatus::Pending;
        $this->requested_at = now();
        $this->save();
    }

    /**
     * Class diagram: approve(). Business rule: the balance must still cover it,
     * in case a payment was refunded or disputed after the request.
     */
    public function approve(): void
    {
        $this->process([PayoutStatus::Pending], PayoutStatus::Approved, function (self $payout) {
            if ($payout->providerProfile->availableBalance() < 0) {
                throw PayoutNotAllowed::notCovered();
            }
        });

        $this->tellProvider('approved', "Your {$this->amountLabel()} payout is approved. It will be sent to bKash {$this->bkash_number}.");
    }

    /**
     * Class diagram: reject(reason). The amount returns to the available balance.
     */
    public function reject(string $reason): void
    {
        $this->process([PayoutStatus::Pending, PayoutStatus::Approved], PayoutStatus::Rejected, function (self $payout) use ($reason) {
            $payout->rejection_reason = $reason;
        });

        $this->tellProvider('rejected', "Your {$this->amountLabel()} payout was rejected: {$reason} The money is back in your balance.");
    }

    /**
     * Class diagram: markPaid(). The admin has sent the money in bKash.
     */
    public function markPaid(): void
    {
        $this->process([PayoutStatus::Approved], PayoutStatus::Paid);

        $this->tellProvider('paid', "Your {$this->amountLabel()} payout was sent to bKash {$this->bkash_number}.");
    }

    /**
     * Move to the next status with the provider and the request locked, so two
     * admins can't handle the same request twice.
     *
     * @param  array<int, PayoutStatus>  $from
     */
    private function process(array $from, PayoutStatus $to, ?Closure $check = null): void
    {
        DB::transaction(function () use ($from, $to, $check) {
            ProviderProfile::query()->whereKey($this->provider_profile_id)->lockForUpdate()->firstOrFail();
            $payout = self::query()->whereKey($this->getKey())->lockForUpdate()->firstOrFail();

            if (! in_array($payout->status, $from, true)) {
                throw PayoutNotAllowed::alreadyHandled();
            }

            if ($check !== null) {
                $check($payout);
            }

            $payout->status = $to;
            $payout->processed_at = now();
            $payout->save();
        });

        $this->refresh();
    }

    private function tellProvider(string $event, string $body): void
    {
        app(NotificationDispatcher::class)->send(
            $this->providerProfile->user,
            'payout.'.$event,
            $body,
            route('provider.earnings.index', absolute: false),
        );
    }
}
