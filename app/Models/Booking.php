<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Hash;

class Booking extends Model
{
    public const STATUSES = ['accepted', 'on_the_way', 'arrived', 'in_progress', 'completed'];
    protected $fillable = ['service_request_id', 'customer_id', 'provider_profile_id', 'service_id', 'scheduled_start', 'scheduled_end', 'agreed_price', 'discount', 'status', 'start_code_hash', 'completed_at', 'customer_confirmed_at'];
    protected $hidden = ['start_code_hash'];
    protected function casts(): array { return ['scheduled_start' => 'datetime', 'scheduled_end' => 'datetime', 'completed_at' => 'datetime', 'customer_confirmed_at' => 'datetime', 'agreed_price' => 'decimal:2', 'discount' => 'decimal:2']; }
    public function customer(): BelongsTo { return $this->belongsTo(User::class, 'customer_id'); }
    public function providerProfile(): BelongsTo { return $this->belongsTo(ProviderProfile::class); }
    public function serviceRequest(): BelongsTo { return $this->belongsTo(ServiceRequest::class); }
    public function service(): BelongsTo { return $this->belongsTo(Service::class); }
    public function updates(): HasMany { return $this->hasMany(JobStatusUpdate::class); }
    public function review(): \Illuminate\Database\Eloquent\Relations\HasOne { return $this->hasOne(Review::class); }
    public function payable(): float { return max(0, (float) $this->agreed_price - (float) $this->discount); }
    public function canTransitionTo(string $status): bool { $position = array_search($this->status, self::STATUSES, true); return $position !== false && (self::STATUSES[$position + 1] ?? null) === $status; }
    public function transitionTo(string $status, ?string $note = null): void { abort_unless($this->canTransitionTo($status), 422, 'Invalid job status transition.'); $this->update(['status' => $status, 'completed_at' => $status === 'completed' ? now() : $this->completed_at]); $this->updates()->create(['status' => $status, 'note' => $note, 'occurred_at' => now()]); }
    public function verifyStartCode(string $code): bool { return $this->start_code_hash !== null && Hash::check($code, $this->start_code_hash); }
    public function eligibleForReview(): bool
    {
        return $this->status === 'completed'
            && $this->customer_confirmed_at !== null
            && $this->payment?->status === 'paid';
    }

    public function payment(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne(Payment::class);
    }

    /**
     * Used by quotation acceptance and future instant-booking flows. The raw
     * customer code is returned once to the caller; only its hash is persisted.
     *
     * @return array{booking: self, startCode: string}
     */
    public static function createFor(array $attributes): array
    {
        $code = (string) random_int(1000, 9999);
        $booking = static::create(array_merge($attributes, [
            'status' => 'accepted',
            'start_code_hash' => Hash::make($code),
        ]));
        $booking->updates()->create(['status' => 'accepted', 'occurred_at' => now()]);

        return ['booking' => $booking, 'startCode' => $code];
    }
}
