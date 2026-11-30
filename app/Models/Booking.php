<?php

namespace App\Models;

use App\Enums\BookingStatus;
use App\Support\Money;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Booking created when a customer accepts a quotation (F5 → F7 / F15).
 */
class Booking extends Model
{
    protected $fillable = [
        'service_request_id',
        'quotation_id',
        'customer_id',
        'provider_profile_id',
        'scheduled_start',
        'scheduled_end',
        'agreed_price',
        'discount',
        'status',
        'start_code_hash',
        'cancelled_at',
        'cancelled_by',
        'is_late_cancellation',
    ];

    protected $attributes = [
        'status' => 'confirmed',
        'discount' => 0,
        'is_late_cancellation' => false,
    ];

    protected function casts(): array
    {
        return [
            'scheduled_start' => 'datetime',
            'scheduled_end' => 'datetime',
            'agreed_price' => 'decimal:2',
            'discount' => 'decimal:2',
            'status' => BookingStatus::class,
            'cancelled_at' => 'datetime',
            'is_late_cancellation' => 'boolean',
        ];
    }

    /** @return BelongsTo<ServiceRequest, $this> */
    public function serviceRequest(): BelongsTo
    {
        return $this->belongsTo(ServiceRequest::class);
    }

    /** @return BelongsTo<Quotation, $this> */
    public function quotation(): BelongsTo
    {
        return $this->belongsTo(Quotation::class);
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

    /**
     * Derived attribute `/ payable` from the class diagram.
     */
    public function payable(): float
    {
        return max(0.0, round((float) $this->agreed_price - (float) $this->discount, 2));
    }

    public function payableLabel(): string
    {
        return Money::bdt($this->payable());
    }
}
