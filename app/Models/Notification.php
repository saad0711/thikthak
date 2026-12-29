<?php

namespace App\Models;

use App\Events\NotificationCreated;
use App\Mail\NotificationEmail;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

class Notification extends Model
{
    // Separate table avoids clashing with Laravel's built-in notifications table.
    protected $table = 'app_notifications';

    protected $fillable = [
        'user_id',
        'event_type',
        'body',
        'url',
        'channel',
        'sent_at',
        'read_at',
    ];

    protected $casts = [
        'sent_at' => 'datetime',
        'read_at' => 'datetime',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    // Class-diagram operation: deliver(). The NotificationDispatcher checks preferences first.
    public function deliver(): void
    {
        try {
            if ($this->channel === 'in_app') {
                event(new NotificationCreated($this));

                return;
            }

            if ($this->channel === 'email' && $this->user?->email) {
                Mail::to($this->user->email)->send(new NotificationEmail($this));
            }
        } catch (Throwable $exception) {
            // The saved notification remains available even if a delivery service is unavailable.
            Log::warning('F11 notification delivery failed.', [
                'notification_id' => $this->id,
                'channel' => $this->channel,
                'error' => $exception->getMessage(),
            ]);
        }
    }

    // e.g. "payment.received" is shown as "Payment received".
    public function title(): string
    {
        return str($this->event_type)->replace(['.', '_'], ' ')->ucfirst()->toString();
    }

    // Class-diagram operation: markRead().
    public function markRead(): void
    {
        if ($this->read_at === null) {
            $this->forceFill(['read_at' => now()])->save();
        }
    }

    public function isUnread(): bool
    {
        return $this->channel === 'in_app' && $this->read_at === null;
    }
}
