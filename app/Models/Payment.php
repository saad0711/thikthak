<?php

namespace App\Models;

use App\Enums\EarningState;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Exceptions\DisputeNotAllowed;
use App\Exceptions\PaymentNotAllowed;
use App\Payments\ReceiptPdf;
use App\Services\NotificationDispatcher;
use App\Support\Money;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * F8: one attempt to pay for a booking, online through a gateway or in cash.
 *
 * Pending → Paid → Refunded. An online attempt the gateway turns down ends as
 * Failed; one the customer abandons ends as Cancelled. The platform commission
 * is worked out and recorded on every payment when it is created.
 */
class Payment extends Model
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
            'method' => PaymentMethod::class,
            'status' => PaymentStatus::class,
            'amount' => 'decimal:2',
            'commission_rate' => 'decimal:2',
            'commission' => 'decimal:2',
            'settled_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Booking, $this> */
    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class);
    }

    /** @return BelongsTo<User, $this> */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'customer_id');
    }

    /** @return BelongsTo<ProviderProfile, $this> */
    public function providerProfile(): BelongsTo
    {
        return $this->belongsTo(ProviderProfile::class);
    }

    /** @return HasMany<Refund, $this> */
    public function refunds(): HasMany
    {
        return $this->hasMany(Refund::class);
    }

    /**
     * Class diagram: initiate(). Start paying for a booking.
     *
     * The booking row is locked so two attempts can't both go through. A new
     * attempt replaces any attempt still pending, except that choosing cash
     * again keeps the cash payment already waiting for the provider.
     */
    public static function initiate(Booking $booking, PaymentMethod $method, ?string $gateway = null): self
    {
        return DB::transaction(function () use ($booking, $method, $gateway) {
            $locked = Booking::query()->whereKey($booking->getKey())->lockForUpdate()->firstOrFail();

            if (! $locked->canBePaid()) {
                throw PaymentNotAllowed::bookingNotPayable();
            }

            $waiting = $locked->pendingPayment();
            if ($method === PaymentMethod::Cash && $waiting?->method === PaymentMethod::Cash) {
                return $waiting;
            }

            $locked->payments()
                ->where('status', PaymentStatus::Pending->value)
                ->update(['status' => PaymentStatus::Cancelled->value]);

            $rate = (float) config('thikthak.payments.commission_percent');
            $amount = $locked->payable();

            $payment = new self;
            $payment->booking()->associate($locked);
            $payment->customer_id = $locked->customer_id;
            $payment->provider_profile_id = $locked->provider_profile_id;
            $payment->method = $method;
            $payment->gateway = $method === PaymentMethod::Online ? $gateway : null;
            $payment->amount = $amount;
            $payment->commission_rate = $rate;
            $payment->commission = round($amount * $rate / 100, 2);
            $payment->transaction_reference = 'TT'.now()->format('ymdHis').Str::upper(Str::random(6));
            $payment->save();

            return $payment;
        });
    }

    /**
     * F9: a promo code covers the whole price, so there is nothing to pay.
     * Record a ৳0 payment that is already Paid, with its receipt.
     */
    public static function settleFree(Booking $booking): self
    {
        return DB::transaction(function () use ($booking) {
            $payment = self::initiate($booking, PaymentMethod::PromoCode);

            if ((float) $payment->amount > 0) {
                throw PaymentNotAllowed::notFree();
            }

            $payment->markPaid();

            return $payment;
        });
    }

    /**
     * Settle the payment: Paid, with the time and the gateway's reference,
     * and its PDF receipt. Safe to call twice (a gateway may report the same
     * payment from both the browser redirect and its server-to-server call).
     *
     * A gateway can confirm an online payment after the customer switched to
     * another method or the attempt was marked failed. The money has moved, so
     * it still settles the booking and replaces any attempt left waiting.
     */
    public function markPaid(?string $gatewayReference = null): void
    {
        $newlyPaid = DB::transaction(function () use ($gatewayReference) {
            // The booking first, in the same order as initiate(), so the two can't deadlock.
            $booking = Booking::query()->whereKey($this->booking_id)->lockForUpdate()->firstOrFail();
            $locked = self::query()->whereKey($this->getKey())->lockForUpdate()->firstOrFail();

            if ($locked->status === PaymentStatus::Paid) {
                $this->setRawAttributes($locked->getAttributes(), true);

                return false;
            }

            $confirmedLate = $gatewayReference !== null
                && $locked->method === PaymentMethod::Online
                && in_array($locked->status, [PaymentStatus::Cancelled, PaymentStatus::Failed], true);

            if ($locked->status !== PaymentStatus::Pending && ! $confirmedLate) {
                throw PaymentNotAllowed::notPending();
            }

            if ($booking->settledPayment() !== null) {
                throw PaymentNotAllowed::alreadyPaid();
            }

            $booking->payments()
                ->whereKeyNot($locked->getKey())
                ->where('status', PaymentStatus::Pending->value)
                ->update(['status' => PaymentStatus::Cancelled->value]);

            $locked->status = PaymentStatus::Paid;
            $locked->gateway_reference = $gatewayReference;
            $locked->settled_at = now();
            $locked->receipt_number = 'RCPT-'.now()->format('Y').'-'.str_pad((string) $locked->getKey(), 6, '0', STR_PAD_LEFT);
            $locked->save();

            $this->setRawAttributes($locked->getAttributes(), true);

            return true;
        });

        if ($this->receipt_path === null) {
            $this->generateReceipt();
        }

        if ($newlyPaid) {
            $this->announcePaid();
        }
    }

    /**
     * Class diagram: confirmCash(). Business rule: cash counts as paid only
     * once the provider confirms they received it.
     */
    public function confirmCash(): void
    {
        if ($this->method !== PaymentMethod::Cash) {
            throw PaymentNotAllowed::notPending();
        }

        $this->markPaid();
    }

    /**
     * The gateway turned the payment down.
     */
    public function fail(): void
    {
        $this->closeAttempt(PaymentStatus::Failed);
    }

    /**
     * The customer left the gateway's checkout without paying.
     */
    public function abandon(): void
    {
        $this->closeAttempt(PaymentStatus::Cancelled);
    }

    private function closeAttempt(PaymentStatus $status): void
    {
        if ($this->status === PaymentStatus::Pending) {
            $this->status = $status;
            $this->save();
        }
    }

    /**
     * Give a paid payment back (admin, or F19 disputes), in full or in part.
     * The platform commission is reversed in proportion. Without an amount, it
     * gives back everything not refunded yet.
     */
    public function refund(User $admin, string $reason, ?float $amount = null, ?Dispute $dispute = null): Refund
    {
        return DB::transaction(function () use ($admin, $reason, $amount, $dispute) {
            $locked = self::query()->whereKey($this->getKey())->lockForUpdate()->firstOrFail();

            if ($locked->status !== PaymentStatus::Paid) {
                throw PaymentNotAllowed::notRefundable();
            }

            $left = $locked->refundableAmount();
            $refundAmount = $amount === null ? $left : round($amount, 2);

            if ($refundAmount <= 0 || $refundAmount > $left) {
                throw DisputeNotAllowed::invalidRefundAmount($left);
            }

            $commissionReversal = $refundAmount >= $left
                ? $locked->netCommission()
                : round($refundAmount * ((float) $locked->commission_rate / 100), 2);

            $refund = $locked->refunds()->create([
                'dispute_id' => $dispute?->getKey(),
                'amount' => $refundAmount,
                'commission_reversal' => $commissionReversal,
                'reason' => $reason,
            ]);
            $refund->process($admin);

            $this->setRawAttributes($locked->fresh()->getAttributes(), true);
            $this->unsetRelation('refunds');

            // A dispute tells both sides about its own refund.
            if ($dispute === null) {
                $this->announceRefund($refund);
            }

            return $refund;
        });
    }

    public function refundedAmount(): float
    {
        return round((float) $this->refunds->sum('amount'), 2);
    }

    /**
     * What can still be given back.
     */
    public function refundableAmount(): float
    {
        return round((float) $this->amount - $this->refundedAmount(), 2);
    }

    /**
     * Some of the money was given back, but not all of it. The payment stays Paid.
     */
    public function isPartlyRefunded(): bool
    {
        return $this->status === PaymentStatus::Paid && $this->refundedAmount() > 0;
    }

    /**
     * The platform's commission after refunds.
     */
    public function netCommission(): float
    {
        return round((float) $this->commission - (float) $this->refunds->sum('commission_reversal'), 2);
    }

    /**
     * Business rule (F19): payout is frozen while an open dispute exists on this booking.
     */
    public function isPayoutFrozen(): bool
    {
        return $this->booking?->isPayoutFrozen() ?? false;
    }

    /**
     * Class diagram: generateReceipt(). Writes the PDF receipt to private
     * storage and returns its path.
     */
    public function generateReceipt(): string
    {
        $path = 'receipts/'.($this->receipt_number ?? $this->transaction_reference).'.pdf';

        Storage::disk('local')->put($path, app(ReceiptPdf::class)->render($this));

        $this->receipt_path = $path;
        $this->saveQuietly();

        return $path;
    }

    /**
     * The receipt PDF, written again if the file has gone missing.
     */
    public function receiptPdf(): string
    {
        if ($this->receipt_path === null || ! Storage::disk('local')->exists($this->receipt_path)) {
            $this->generateReceipt();
        }

        return Storage::disk('local')->get($this->receipt_path);
    }

    public function hasReceipt(): bool
    {
        return in_array($this->status, [PaymentStatus::Paid, PaymentStatus::Refunded], true);
    }

    /**
     * What the provider keeps after refunds and the platform's commission.
     */
    public function providerShare(): float
    {
        return round($this->refundableAmount() - $this->netCommission(), 2);
    }

    /**
     * F16: how this payment changes the balance ThikThak owes the provider.
     *
     * Online, ThikThak holds the money, so the provider's share is added. Cash
     * is already in the provider's hands, so only what they owe ThikThak (the
     * commission, and anything refunded) is taken off.
     */
    public function balanceChange(): float
    {
        return $this->method === PaymentMethod::Cash
            ? round($this->providerShare() - (float) $this->amount, 2)
            : $this->providerShare();
    }

    /**
     * When the hold period ends and the money can be withdrawn.
     */
    public function availableFrom(): CarbonInterface
    {
        return $this->settled_at->copy()->addDays((int) config('thikthak.payouts.hold_days'));
    }

    /**
     * Business rules (F16): online money is Pending during the hold period, and
     * Frozen while a dispute is open. Money the provider owes counts at once.
     */
    public function earningState(): EarningState
    {
        return match (true) {
            $this->status === PaymentStatus::Refunded => EarningState::Refunded,
            $this->method === PaymentMethod::Cash => EarningState::Cash,
            $this->isPayoutFrozen() => EarningState::Frozen,
            $this->availableFrom()->isFuture() => EarningState::Pending,
            default => EarningState::Available,
        };
    }

    /**
     * F11: tell both sides a payment went through.
     */
    private function announcePaid(): void
    {
        if ((float) $this->amount <= 0) {
            return;
        }

        $notifications = app(NotificationDispatcher::class);
        $service = $this->booking->serviceRequest->service->name;
        $url = route('payments.show', $this, false);

        if ($this->method === PaymentMethod::Online) {
            $notifications->send($this->providerProfile->user, 'payment.received', "{$this->customer->name} paid {$this->amountLabel()} online for {$service}.", $url);
        }

        $notifications->send($this->customer, 'payment.confirmed', "Your {$this->amountLabel()} payment for {$service} is confirmed. Your receipt is ready.", $url);
    }

    private function announceRefund(Refund $refund): void
    {
        $service = $this->booking->serviceRequest->service->name;
        $body = Money::bdt($refund->amount)." of the {$this->amountLabel()} payment for {$service} was refunded: {$refund->reason}";

        foreach ([$this->customer, $this->providerProfile->user] as $recipient) {
            app(NotificationDispatcher::class)->send($recipient, 'payment.refunded', $body, route('payments.show', $this, false));
        }
    }

    public function amountLabel(): string
    {
        return Money::bdt($this->amount);
    }

    public function methodLabel(): string
    {
        return match (true) {
            $this->method === PaymentMethod::Cash => 'Cash, confirmed by the provider',
            $this->method === PaymentMethod::PromoCode => 'Covered by a promo code',
            $this->gateway === 'sslcommerz' => 'Online (SSLCommerz sandbox)',
            default => 'Online (ThikThak test gateway)',
        };
    }

    #[Scope]
    protected function settled(Builder $query): void
    {
        $query->whereIn('status', [PaymentStatus::Paid->value, PaymentStatus::Refunded->value]);
    }
}
