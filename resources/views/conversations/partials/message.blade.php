{{-- One chat bubble. Needs: $message, $me (the logged-in user), $contactsVisible (true/false). --}}
@php($mine = $message->isSentBy($me))
<div class="flex {{ $mine ? 'justify-end' : 'justify-start' }}">
    <div class="max-w-md rounded-lg px-3 py-2 {{ $mine ? 'bg-teal-700 text-white' : 'bg-stone-200 text-stone-900' }}">

        @if ($message->body)
            <p class="whitespace-pre-line break-words">{{ $message->displayBody($contactsVisible) }}</p>
        @endif

        @if ($message->attachment_path)
            <a href="{{ route('messages.attachment', $message) }}" target="_blank" class="underline text-sm">View attachment</a>
        @endif

        <p class="text-xs mt-1 {{ $mine ? 'text-teal-100' : 'text-stone-500' }}">
            {{ $message->created_at->format('d M, h:i A') }}
            @if ($mine && $message->read_at)
                <span class="ml-1">Seen</span>
            @endif
        </p>
    </div>
</div>
