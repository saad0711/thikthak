<?php

namespace App\Models;

use App\Enums\ModerationActionType;
use App\Exceptions\ModerationNotAllowed;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

/**
 * F10: a customer's review of one completed, paid booking.
 *
 * Three scores (quality, punctuality, value) from 1 to 5, an optional comment,
 * photos, and one reply from the provider. Other users can report a review; an
 * admin then keeps or hides it (F20 moderation log). Hidden reviews don't show
 * and don't count towards the provider's rating.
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

    /**
     * In upload order.
     *
     * @return HasMany<ReviewPhoto, $this>
     */
    public function photos(): HasMany
    {
        return $this->hasMany(ReviewPhoto::class)->orderBy('sort_order')->orderBy('id');
    }

    /** @return HasMany<ReviewReport, $this> */
    public function reports(): HasMany
    {
        return $this->hasMany(ReviewReport::class);
    }

    /**
     * Reports an admin hasn't decided on yet.
     *
     * @return HasMany<ReviewReport, $this>
     */
    public function openReports(): HasMany
    {
        return $this->reports()->whereNull('resolved_at');
    }

    /**
     * Visible reviews waiting for an admin's decision.
     */
    #[Scope]
    protected function reported(Builder $query): void
    {
        $query->where('moderation_status', self::VISIBLE)->whereHas('openReports');
    }

    public function isHidden(): bool
    {
        return $this->moderation_status === self::HIDDEN;
    }

    /**
     * Any customer or provider can report a visible review, except its author.
     * (Admins hide reviews themselves.)
     */
    public function canBeReportedBy(User $user): bool
    {
        return ! $this->isHidden() && ! $user->isAdmin() && $this->customer_id !== $user->id;
    }

    public function isReportedBy(User $user): bool
    {
        return $this->reports->contains('user_id', $user->id);
    }

    /**
     * An admin's decision: hide or keep a visible review, or restore a hidden
     * one. It closes the open reports and is logged like every other
     * moderation action (F20).
     */
    public function moderate(User $admin, ModerationActionType $action, string $reason): ModerationAction
    {
        if (! $admin->isAdmin()) {
            throw ModerationNotAllowed::notAdmin();
        }

        return DB::transaction(function () use ($admin, $action, $reason) {
            $review = self::query()->whereKey($this->getKey())->lockForUpdate()->firstOrFail();

            $allowed = match ($action) {
                ModerationActionType::HideReview => ! $review->isHidden(),
                ModerationActionType::KeepReview => ! $review->isHidden() && $review->openReports()->exists(),
                ModerationActionType::RestoreReview => $review->isHidden(),
                default => false,
            };

            if (! $allowed) {
                throw ModerationNotAllowed::reviewAlreadyHandled();
            }

            $review->moderation_status = $action === ModerationActionType::HideReview ? self::HIDDEN : self::VISIBLE;
            $review->save();
            $review->openReports()->update(['resolved_at' => now()]);

            $log = new ModerationAction(['action' => $action, 'reason' => $reason]);
            $log->admin()->associate($admin);
            $log->target()->associate($review->customer);
            $log->review()->associate($review);
            $log->save();

            return $log;
        });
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
