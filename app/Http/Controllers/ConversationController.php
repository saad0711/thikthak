<?php

namespace App\Http\Controllers;

use App\Http\Requests\StartConversationRequest;
use App\Models\Conversation;
use App\Models\ServiceRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class ConversationController extends Controller
{
    // Inbox: all my chats, newest activity first, with an unread count.
    public function index(Request $request)
    {
        $me = $request->user();

        $conversations = Conversation::where(function ($query) use ($me) {
                $query->where('customer_id', $me->id)->orWhere('provider_id', $me->id);
            })
            ->with(['serviceRequest', 'customer', 'provider', 'latestMessage'])
            // unread_count = messages from the other person that I have not read yet.
            ->withCount(['messages as unread_count' => function ($query) use ($me) {
                $query->where('sender_id', '!=', $me->id)->whereNull('read_at');
            }])
            ->orderByDesc('updated_at')
            ->get();

        return view('conversations.index', [
            'conversations' => $conversations,
            'me' => $me,
        ]);
    }

    // One chat. Only the two people in it may open it.
    public function show(Request $request, Conversation $conversation)
    {
        Gate::authorize('view', $conversation);

        $me = $request->user();
        $conversation->load(['serviceRequest', 'customer', 'provider']);

        // Oldest first.
        $messages = $conversation->messages()->orderBy('id')->get();

        // Opening the chat means I have read the other person's messages.
        $conversation->markAllReadFor($me);

        return view('conversations.show', [
            'conversation' => $conversation,
            'messages' => $messages,
            'me' => $me,
            'other' => $conversation->otherParty($me),
            'contactsVisible' => $conversation->contactsVisible(),
            'readOnly' => $conversation->isReadOnly(),
            'lastId' => $messages->max('id') ?? 0,
        ]);
    }

    // Start a chat about a request (or open it if it already exists).
    // Who may do this is checked in StartConversationRequest.
    public function store(StartConversationRequest $request, ServiceRequest $serviceRequest)
    {
        $me = $request->user();

        // A provider chats as themselves. A customer chooses the provider.
        $providerId = $me->role === 'provider' ? $me->id : $request->input('provider_id');

        $conversation = Conversation::firstOrCreate(
            ['service_request_id' => $serviceRequest->id, 'provider_id' => $providerId],
            ['customer_id' => $serviceRequest->customer_id]
        );

        return redirect()->route('conversations.show', $conversation);
    }
}
