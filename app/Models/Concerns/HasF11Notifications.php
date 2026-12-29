<?php

namespace App\Models\Concerns;

use App\Models\Notification;
use App\Models\NotificationPreference;
use Illuminate\Database\Eloquent\Relations\HasMany;

trait HasF11Notifications
{
    public function appNotifications(): HasMany
    {
        return $this->hasMany(Notification::class, 'user_id')->where('channel', 'in_app');
    }

    public function notificationPreferences(): HasMany
    {
        return $this->hasMany(NotificationPreference::class, 'user_id');
    }

    public function unreadAppNotifications(): HasMany
    {
        return $this->appNotifications()->whereNull('read_at');
    }
}
