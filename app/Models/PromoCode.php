<?php

namespace App\Models;

use App\Support\Money;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * F9: a discount code the admin creates and the customer applies at checkout.
 *
 * Percentage or fixed amount, with a minimum spend, an optional maximum
 * discount, validity dates, an optional service category, and total and
 * per-customer usage limits. The discount never exceeds the order total.
 */
class PromoCode extends Model
{
    public const PERCENTAGE = 'percentage';

    public const FIXED = 'fixed';

    protected $fillable = [
        'code',
        'discount_type',
        'discount_value',
        'min_order_amount',
        'max_discount',
        'starts_at',
        'expires_at',
        'service_category_id',
        'total_usage_limit',
        'per_user_usage_limit',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'starts_at' => 'datetime',
            'expires_at' => 'datetime',
            'is_active' => 'boolean',
            'discount_value' => 'decimal:2',
            'min_order_amount' => 'decimal:2',
            'max_discount' => 'decimal:2',
            'total_usage_limit' => 'integer',
            'per_user_usage_limit' => 'integer',
        ];
    }

    /** @return BelongsTo<ServiceCategory, $this> */
    public function category(): BelongsTo
    {
        return $this->belongsTo(ServiceCategory::class, 'service_category_id');
    }

    /** @return HasMany<PromoRedemption, $this> */
    public function redemptions(): HasMany
    {
        return $this->hasMany(PromoRedemption::class);
    }

    public static function findByCode(string $code): ?self
    {
        return self::query()->where('code', self::normalise($code))->first();
    }

    public static function normalise(string $code): string
    {
        return strtoupper(trim($code));
    }

    /**
     * Why this code can't be used on the booking, or null if it can.
     * Each limit gives its own clear reason.
     */
    public function rejectionReason(Booking $booking): ?string
    {
        if (! $this->is_active) {
            return 'This promo code is not active.';
        }

        if (now()->lt($this->starts_at)) {
            return 'This promo code can be used from '.$this->starts_at->format('j M Y, g:i a').'.';
        }

        if (now()->gt($this->expires_at)) {
            return 'This promo code expired on '.$this->expires_at->format('j M Y').'.';
        }

        if ((float) $booking->agreed_price < (float) $this->min_order_amount) {
            return 'This promo code needs a booking of at least '.Money::bdt($this->min_order_amount).'.';
        }

        $categoryId = $booking->serviceRequest?->service?->service_category_id;
        if ($this->service_category_id !== null && $categoryId !== $this->service_category_id) {
            return 'This promo code only works for '.($this->category?->name ?? 'another category').' services.';
        }

        if ($this->total_usage_limit !== null && $this->redemptions()->count() >= $this->total_usage_limit) {
            return 'This promo code has reached its usage limit.';
        }

        if ($this->per_user_usage_limit !== null
            && $this->redemptions()->where('user_id', $booking->customer_id)->count() >= $this->per_user_usage_limit) {
            return 'You have already used this promo code the maximum number of times.';
        }

        return null;
    }

    /**
     * The discount on this booking: capped at the maximum discount, and never
     * more than the booking's price.
     */
    public function discountFor(Booking $booking): float
    {
        $price = (float) $booking->agreed_price;

        $amount = $this->discount_type === self::PERCENTAGE
            ? $price * (float) $this->discount_value / 100
            : (float) $this->discount_value;

        if ($this->max_discount !== null) {
            $amount = min($amount, (float) $this->max_discount);
        }

        return round(min($amount, $price), 2);
    }

    /**
     * Apply the code to the booking. The code and booking rows are locked so two
     * customers can't both take the last use, and a booking can't get two codes.
     *
     * @throws InvalidArgumentException with the reason the code was turned down
     */
    public function redeem(Booking $booking): PromoRedemption
    {
        return DB::transaction(function () use ($booking) {
            $code = self::query()->whereKey($this->getKey())->lockForUpdate()->firstOrFail();
            $locked = Booking::query()->whereKey($booking->getKey())->lockForUpdate()->firstOrFail();

            if (! $locked->canApplyPromoCode()) {
                throw new InvalidArgumentException('A promo code can no longer be applied to this booking.');
            }

            if ($reason = $code->rejectionReason($locked)) {
                throw new InvalidArgumentException($reason);
            }

            $discount = $code->discountFor($locked);

            $locked->update(['discount' => $discount]);

            $redemption = $code->redemptions()->create([
                'booking_id' => $locked->id,
                'user_id' => $locked->customer_id,
                'discount_amount' => $discount,
            ]);

            // Nothing left to pay, so the booking counts as paid straight away (F8).
            if ($locked->payable() <= 0) {
                Payment::settleFree($locked);
            }

            return $redemption;
        });
    }

    public function discountLabel(): string
    {
        return $this->discount_type === self::PERCENTAGE
            ? rtrim(rtrim((string) $this->discount_value, '0'), '.').'%'
            : Money::bdt($this->discount_value);
    }

    public function isCurrentlyValid(): bool
    {
        return $this->is_active && now()->between($this->starts_at, $this->expires_at);
    }
}
