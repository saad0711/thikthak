<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Message extends Model
{
    // What replaces a hidden email address or phone number.
    public const HIDDEN_TEXT = '[contact hidden]';

    protected $fillable = ['sender_id', 'body', 'attachment_path'];

    protected $casts = [
        'read_at' => 'datetime',
    ];

    public function conversation(): BelongsTo
    {
        return $this->belongsTo(Conversation::class);
    }

    public function sender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sender_id');
    }

    // Did this user write the message?
    public function isSentBy(User $user): bool
    {
        return (int) $this->sender_id === (int) $user->id;
    }

    // Class diagram: markRead(). Sets read_at once (never overwrites it).
    public function markRead(): void
    {
        if ($this->read_at === null) {
            $this->read_at = now();
            $this->save();
        }
    }

    // The text to show on screen.
    // Before the booking is confirmed, email addresses and phone numbers are replaced.
    // The original text stays in the database, so it shows again once contacts are visible.
    // This is a best-effort filter, not a perfect one.
    public function displayBody(bool $contactsVisible): string
    {
        $body = (string) $this->body;

        if ($contactsVisible) {
            return $body;
        }

        // Email addresses.
        $body = preg_replace('/[A-Z0-9._%+\-]+@[A-Z0-9.\-]+\.[A-Z]{2,}/i', self::HIDDEN_TEXT, $body);

        // Phone numbers: digits that may be separated by spaces or dashes, with 9 or more digits in total.
        // (So a date such as 2026-11-28 and a price such as 5000 stay visible.)
        $body = preg_replace_callback('/\+?\d[\d\s\-]{7,}\d/', function ($match) {
            $digitCount = strlen(preg_replace('/\D/', '', $match[0]));

            return $digitCount >= 9 ? self::HIDDEN_TEXT : $match[0];
        }, $body);

        return $body;
    }
}
