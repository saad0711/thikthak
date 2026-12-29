@extends('layouts.app')

@section('title', 'Chat with ' . $other->name)

@section('content')
<div class="mx-auto max-w-3xl space-y-4">

    <a href="{{ route('conversations.index') }}" class="text-sm link">Back to messages</a>

    {{-- Header: who I am talking to, about which request, and the contact details rule --}}
    <div class="card">
        <h1 class="text-xl font-bold">{{ $other->name }}</h1>
        <p class="text-sm text-stone-600">About the request: {{ $conversation->serviceRequest->title }}</p>

        @if ($contactsVisible)
            <div class="mt-3 text-sm bg-emerald-50 border border-emerald-200 rounded p-2">
                <p class="font-medium">Contact details</p>
                @if ($other->phone)
                    <p>Phone: {{ $other->phone }}</p>
                @endif
                <p>Email: {{ $other->email }}</p>
            </div>
        @else
            <p class="mt-3 text-sm bg-amber-50 border border-amber-200 rounded p-2">
                Phone numbers and email addresses stay hidden until the booking is confirmed.
            </p>
        @endif
    </div>

    {{-- Validation errors (the same message is shown only once) --}}
    @if ($errors->any())
        <div class="bg-rose-100 border border-rose-300 text-rose-800 p-3 rounded">
            <ul class="list-disc ml-5">
                @foreach (collect($errors->all())->unique() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    {{-- The messages --}}
    <div id="chat-box" class="card p-4 space-y-3 overflow-y-auto" style="height: 420px;">
        @forelse ($messages as $message)
            @include('conversations.partials.message', ['message' => $message, 'me' => $me, 'contactsVisible' => $contactsVisible])
        @empty
            <p id="empty-note" class="text-stone-500 text-center">No messages yet. Say hello.</p>
        @endforelse
    </div>

    {{-- Send form, or a notice if the chat is closed --}}
    @if ($readOnly)
        <p class="rounded border border-stone-200 bg-stone-100 p-3 text-stone-700">
            This conversation is closed. You can still read it, but you cannot send new messages.
        </p>
    @else
        <form method="POST" action="{{ route('messages.store', $conversation) }}" enctype="multipart/form-data"
              class="card space-y-3">
            @csrf

            <label for="body" class="label">Your message (up to 2000 characters)</label>
            <textarea id="body" name="body" rows="3" maxlength="2000" class="input">{{ old('body') }}</textarea>

            <div class="flex flex-wrap items-center justify-between gap-3">
                <div>
                    <label for="attachment" class="label">Attach a file (optional: JPG, PNG, WebP or PDF, up to 2 MB)</label>
                    <input type="file" id="attachment" name="attachment" accept=".jpg,.jpeg,.png,.webp,.pdf">
                </div>
                <button type="submit" class="btn-primary">Send message</button>
            </div>
        </form>
    @endif

</div>

<script>
    var box = document.getElementById('chat-box');
    var lastId = {{ $lastId }};
    var pollUrl = "{{ route('messages.poll', $conversation) }}";

    // Show the newest messages first.
    box.scrollTop = box.scrollHeight;

    // Every 3 seconds, ask the server: "any messages newer than lastId?"
    // (The same way as the notification center, so no extra server is needed.)
    setInterval(function () {
        fetch(pollUrl + '?after=' + lastId, { headers: { 'Accept': 'application/json' } })
            .then(function (response) { return response.json(); })
            .then(function (data) {
                if (data.html !== '') {
                    var note = document.getElementById('empty-note');
                    if (note) { note.remove(); }

                    box.insertAdjacentHTML('beforeend', data.html);
                    lastId = data.last_id;
                    box.scrollTop = box.scrollHeight;
                }
            })
            .catch(function () {
                // No internet or logged out: ignore and try again in 3 seconds.
            });
    }, 3000);
</script>
@endsection
