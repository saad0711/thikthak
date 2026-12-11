<?php

namespace App\Policies;

use App\Models\Conversation;
use App\Models\ServiceRequest;
use App\Models\User;

// "Who is allowed to do what?" for chats. Laravel finds this class by its name.
class ConversationPolicy
{
    // Only the two people in the chat may open it.
    public function view(User $user, Conversation $conversation): bool
    {
        return $conversation->includes($user);
    }

    // Only the two people may write, and only while the chat is not read-only.
    public function send(User $user, Conversation $conversation): bool
    {
        return $conversation->includes($user) && ! $conversation->isReadOnly();
    }

    // Who may start a chat about a request?
    // A provider: about any request that is still open.
    // A customer: only about their own request.
    public function create(User $user, ServiceRequest $serviceRequest): bool
    {
        // status and role are enums, so compare their values / use the User helpers.
        if (in_array($serviceRequest->status->value, Conversation::CLOSED_REQUEST_STATUSES, true)) {
            return false;
        }

        if ($user->isProvider()) {
            return true;
        }

        return $user->isCustomer() && (int) $user->id === (int) $serviceRequest->customer_id;
    }
}
