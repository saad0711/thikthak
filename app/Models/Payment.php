<?php

namespace App\Models;

use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Exceptions\DisputeNotAllowed;
use App\Exceptions\PaymentNotAllowed;
use App\Payments\ReceiptPdf;
use App\Support\Money;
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
        DB::transaction(function () use ($gatewayReference) {
            // The booking first, in the same order as initiate(), so the two can't deadlock.
            $booking = Booking::query()->whereKey($this->booking_id)->lockForUpdate()->firstOrFail();
            $locked = self::query()->whereKey($this->getKey())->lockForUpdate()->firstOrFail();

            if ($locked->status === PaymentStatus::Paid) {
                $this->setRawAttributes($locked->getAttributes(), true);

                return;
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
        });

        if ($this->receipt_path === null) {
            $this->generateReceipt();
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
     * Give a paid payment back (admin, or F19 disputes — full or partial).
     * The platform commission is reversed proportionally with it.
     */
    public function refund(User $admin, string $reason, ?float $amount = null, ?Dispute $dispute = null): Refund
    {
        return DB::transaction(function () use ($admin, $reason, $amount, $dispute) {
            $locked = self::query()->whereKey($this->getKey())->lockForUpdate()->firstOrFail();

            if ($locked->status !== PaymentStatus::Paid) {
                throw PaymentNotAllowed::notRefundable();
            }

            $totalAmount = (float) $locked->amount;
            $refundAmount = $amount === null ? $totalAmount : round($amount, 2);

            if ($refundAmount <= 0 || $refundAmount > $totalAmount) {
                throw DisputeNotAllowed::invalidRefundAmount($totalAmount);
            }

            $commissionReversal = $refundAmount >= $totalAmount
                ? (float) $locked->commission
                : round($refundAmount * ((float) $locked->commission_rate / 100), 2);

            $refund = $locked->refunds()->create([
                'dispute_id' => $dispute?->getKey(),
                'amount' => $refundAmount,
                'commission_reversal' => $commissionReversal,
                'reason' => $reason,
            ]);
            $refund->process($admin);

            $this->setRawAttributes($locked->fresh()->getAttributes(), true);

            return $refund;
        });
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
     * What the provider keeps after the platform's commission.
     */
    public function providerShare(): float
    {
        return round((float) $this->amount - (float) $this->commission, 2);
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
