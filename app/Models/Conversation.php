<?php

namespace App\Models;

use App\Services\NotificationDispatcher;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Str;

class Conversation extends Model
{
    // Request statuses that close the chat (the chat becomes read-only).
    // If F4 uses different words for its statuses, change them here. This is the only place.
    public const CLOSED_REQUEST_STATUSES = ['completed', 'expired', 'cancelled'];

    // Booking statuses where the booking is confirmed (contact details become visible).
    // These are the values of App\Enums\BookingStatus (F5 / F7 / F15).
    public const CONFIRMED_BOOKING_STATUSES = ['confirmed', 'rescheduled', 'on_the_way', 'arrived', 'in_progress', 'completed'];

    // Booking statuses where the booking is over (the chat becomes read-only).
    public const FINISHED_BOOKING_STATUSES = ['completed', 'cancelled'];

    protected $fillable = ['service_request_id', 'customer_id', 'provider_id', 'booking_id'];

    // ----- Relationships -----

    public function serviceRequest(): BelongsTo
    {
        return $this->belongsTo(ServiceRequest::class);
    }

    // The customer and the provider are both rows of the users table.
    public function customer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'customer_id');
    }

    public function provider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'provider_id');
    }

    // All messages. (Where the order matters, we add ->orderBy('id') for oldest first.)
    public function messages(): HasMany
    {
        return $this->hasMany(Message::class);
    }

    // Only the newest message (used for the preview line in the inbox).
    public function latestMessage(): HasOne
    {
        return $this->hasOne(Message::class)->latestOfMany();
    }

    // ----- Who is in this chat? -----

    // True if the user is the customer or the provider of this chat.
    public function includes(User $user): bool
    {
        return (int) $user->id === (int) $this->customer_id
            || (int) $user->id === (int) $this->provider_id;
    }

    // The person I am chatting with.
    public function otherParty(User $me): User
    {
        return (int) $me->id === (int) $this->customer_id ? $this->provider : $this->customer;
    }

    // ----- Booking rules (class diagram: contactsVisible, isReadOnly) -----

    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class);
    }

    // The booking this chat continues in: the one linked to the chat, or else the
    // request's booking if it went to this chat's provider (F5 accepted quote or
    // F7 booked slot). Null if there is no booking yet.
    public function currentBooking(): ?Booking
    {
        if ($this->booking_id !== null) {
            return $this->booking;
        }

        $booking = $this->serviceRequest?->booking;

        return $booking !== null && (int) $booking->providerProfile?->user_id === (int) $this->provider_id
            ? $booking
            : null;
    }

    // The status of that booking, e.g. "confirmed" (null if there is no booking yet).
    public function bookingStatus(): ?string
    {
        return $this->currentBooking()?->status->value;
    }

    // Contact details (phone, email) are visible only after the booking is confirmed.
    public function contactsVisible(): bool
    {
        return in_array($this->bookingStatus(), self::CONFIRMED_BOOKING_STATUSES, true);
    }

    // A read-only chat can be read but nobody can send new messages.
    public function isReadOnly(): bool
    {
        $bookingStatus = $this->bookingStatus();

        // There is a booking: the chat closes when the booking is over.
        if ($bookingStatus !== null) {
            return in_array($bookingStatus, self::FINISHED_BOOKING_STATUSES, true);
        }

        // No booking yet: the chat closes when the request itself is closed.
        return in_array($this->serviceRequest->status->value, self::CLOSED_REQUEST_STATUSES, true);
    }

    // ----- Actions -----

    // Class diagram: send(text, attachment) : Message
    // F11: the other person gets one notification per chat until they read it, not one per message.
    public function send(User $sender, ?string $body, ?string $attachmentPath = null): Message
    {
        $message = $this->messages()->create([
            'sender_id' => $sender->id,
            'body' => $body,
            'attachment_path' => $attachmentPath,
        ]);

        // Move this chat to the top of the inbox.
        $this->touch();

        $other = $this->otherParty($sender);
        if (! $this->unreadNotificationsFor($other)->exists()) {
            app(NotificationDispatcher::class)->send($other, 'message.received', "{$sender->name} sent you a message.", $this->path());
        }

        return $message;
    }

    private function path(): string
    {
        return route('conversations.show', $this, false);
    }

    private function unreadNotificationsFor(User $user): HasMany
    {
        return $user->unreadAppNotifications()->where('event_type', 'message.received')->where('url', $this->path());
    }

    // Mark every message from the OTHER person as read (my own messages stay as they are).
    public function markAllReadFor(User $user): void
    {
        $this->messages()
            ->where('sender_id', '!=', $user->id)
            ->whereNull('read_at')
            ->update(['read_at' => now()]);

        $this->unreadNotificationsFor($user)->update(['read_at' => now()]);
    }

    // One short line for the inbox list.
    public function previewText(): string
    {
        $last = $this->latestMessage;

        if ($last === null) {
            return 'No messages yet';
        }

        if ($last->body) {
            return Str::limit($last->displayBody($this->contactsVisible()), 60);
        }

        return 'Sent an attachment';
    }
}
