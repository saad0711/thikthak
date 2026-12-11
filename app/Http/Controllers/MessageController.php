<?php

namespace App\Http\Controllers;

use App\Http\Requests\SendMessageRequest;
use App\Models\Conversation;
use App\Models\Message;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;

class MessageController extends Controller
{
    // Send a message. Who may send is checked in SendMessageRequest.
    public function store(SendMessageRequest $request, Conversation $conversation)
    {
        // Attachments go on the PRIVATE disk (not public), so only the two people can open them.
        $attachmentPath = null;
        if ($request->hasFile('attachment')) {
            $attachmentPath = $request->file('attachment')->store('chat-attachments', 'local');
        }

        $conversation->send($request->user(), $request->input('body'), $attachmentPath);

        return redirect()->route('conversations.show', $conversation);
    }

    // Called by the chat page every 3 seconds. Returns only the messages newer than ?after=ID.
    public function poll(Request $request, Conversation $conversation)
    {
        Gate::authorize('view', $conversation);

        $me = $request->user();
        $after = (int) $request->query('after', 0);

        $messages = $conversation->messages()->where('id', '>', $after)->orderBy('id')->get();
        $conversation->markAllReadFor($me);

        // The server draws each message (so the text is escaped safely). The browser only adds it.
        $contactsVisible = $conversation->contactsVisible();
        $html = '';
        foreach ($messages as $message) {
            $html .= view('conversations.partials.message', [
                'message' => $message,
                'me' => $me,
                'contactsVisible' => $contactsVisible,
            ])->render();
        }

        return response()->json([
            'html' => $html,
            'last_id' => $messages->max('id') ?? $after,
        ]);
    }

    // Open an attachment. Only the two people in the chat may do this.
    public function attachment(Message $message)
    {
        Gate::authorize('view', $message->conversation);

        abort_if(empty($message->attachment_path), 404);

        return Storage::disk('local')->response(
            $message->attachment_path,
            null,
            ['X-Content-Type-Options' => 'nosniff']
        );
    }
}
