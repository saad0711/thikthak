<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class NotificationPreference extends Model
{
    public const CHANNELS = ['in_app', 'email'];

    protected $fillable = ['user_id', 'channel', 'enabled'];

    protected $casts = ['enabled' => 'boolean'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    // If no preference has been saved, the channel is enabled by default.
    public static function enabledFor(User $user, string $channel): bool
    {
        $preference = static::query()
            ->where('user_id', $user->id)
            ->where('channel', $channel)
            ->first();

        return $preference === null ? true : (bool) $preference->enabled;
    }

    // Class-diagram operation: setEnabled(value).
    public function setEnabled(bool $value): void
    {
        $this->enabled = $value;
        $this->save();
    }
}
