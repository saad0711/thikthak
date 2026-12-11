<?php

namespace App\Models;

use App\Enums\ModerationActionType;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * F20: one entry in the moderation log: which admin did what to whom, why,
 * and when (created_at).
 */
#[Fillable(['action', 'reason', 'suspended_until'])]
class ModerationAction extends Model
{
    protected function casts(): array
    {
        return [
            'action' => ModerationActionType::class,
            'suspended_until' => 'datetime',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function admin(): BelongsTo
    {
        return $this->belongsTo(User::class, 'admin_id');
    }

    /**
     * The user the action was taken on.
     *
     * @return BelongsTo<User, $this>
     */
    public function target(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function summary(): string
    {
        return match ($this->action) {
            ModerationActionType::Suspend => 'Suspended until '.$this->suspended_until?->format('j M Y, g:i a'),
            ModerationActionType::Ban => 'Banned',
            ModerationActionType::Reinstate => 'Reinstated',
        };
    }
}
