<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * F10: a customer's review of one completed, paid booking.
 *
 * Three scores (quality, punctuality, value) from 1 to 5, an optional comment,
 * and one reply from the provider. Hidden reviews (moderated by an admin, F20)
 * don't show and don't count towards the provider's rating.
 */
class Review extends Model
{
    public const VISIBLE = 'visible';

    public const HIDDEN = 'hidden';

    protected $fillable = [
        'booking_id',
        'customer_id',
        'provider_profile_id',
        'quality_score',
        'punctuality_score',
        'value_score',
        'comment',
    ];

    protected $attributes = [
        'moderation_status' => self::VISIBLE,
    ];

    protected function casts(): array
    {
        return [
            'quality_score' => 'integer',
            'punctuality_score' => 'integer',
            'value_score' => 'integer',
            'replied_at' => 'datetime',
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

    public function overallScore(): float
    {
        return round(($this->quality_score + $this->punctuality_score + $this->value_score) / 3, 2);
    }

    /**
     * The provider can reply once.
     */
    public function canBeRepliedToBy(?ProviderProfile $provider): bool
    {
        return $provider !== null
            && $this->provider_profile_id === $provider->id
            && $this->provider_reply === null;
    }

    public function reply(string $text): void
    {
        $this->forceFill(['provider_reply' => $text, 'replied_at' => now()])->save();
    }
}
