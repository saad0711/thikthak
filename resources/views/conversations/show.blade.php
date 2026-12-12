@extends('layouts.app')

@section('title', 'Chat with ' . $other->name . ' - ThikThak')

@section('content')
<div class="max-w-3xl mx-auto py-8 px-4 space-y-4">

    <a href="{{ route('conversations.index') }}" class="text-sm text-blue-600 hover:underline">Back to messages</a>

    {{-- Header: who I am talking to, about which request, and the contact details rule --}}
    <div class="bg-white p-4 rounded shadow">
        <h1 class="text-xl font-bold">{{ $other->name }}</h1>
        <p class="text-sm text-gray-600">About the request: {{ $conversation->serviceRequest->title }}</p>

        @if ($contactsVisible)
            <div class="mt-3 text-sm bg-green-50 border border-green-200 rounded p-2">
                <p class="font-medium">Contact details</p>
                @if ($other->phone)
                    <p>Phone: {{ $other->phone }}</p>
                @endif
                <p>Email: {{ $other->email }}</p>
            </div>
        @else
            <p class="mt-3 text-sm bg-yellow-50 border border-yellow-200 rounded p-2">
                Phone numbers and email addresses stay hidden until the booking is confirmed.
            </p>
        @endif
    </div>

    {{-- Validation errors (the same message is shown only once) --}}
    @if ($errors->any())
        <div class="bg-red-100 border border-red-300 text-red-800 p-3 rounded">
            <ul class="list-disc ml-5">
                @foreach (collect($errors->all())->unique() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    {{-- The messages --}}
    <div id="chat-box" class="bg-white rounded shadow p-4 space-y-3 overflow-y-auto" style="height: 420px;">
        @forelse ($messages as $message)
            @include('conversations.partials.message', ['message' => $message, 'me' => $me, 'contactsVisible' => $contactsVisible])
        @empty
            <p id="empty-note" class="text-gray-500 text-center">No messages yet. Say hello.</p>
        @endforelse
    </div>

    {{-- Send form, or a notice if the chat is closed --}}
    @if ($readOnly)
        <p class="bg-gray-100 border rounded p-3 text-gray-700">
            This conversation is closed. You can still read it, but you cannot send new messages.
        </p>
    @else
        <form method="POST" action="{{ route('messages.store', $conversation) }}" enctype="multipart/form-data"
              class="bg-white p-4 rounded shadow space-y-3">
            @csrf

            <label for="body" class="block text-sm font-medium">Your message (up to 2000 characters)</label>
            <textarea id="body" name="body" rows="3" maxlength="2000" class="border rounded p-2 w-full">{{ old('body') }}</textarea>

            <div class="flex flex-wrap items-center justify-between gap-3">
                <div>
                    <label for="attachment" class="block text-sm font-medium">Attach a file (optional: JPG, PNG, WebP or PDF, up to 2 MB)</label>
                    <input type="file" id="attachment" name="attachment" accept=".jpg,.jpeg,.png,.webp,.pdf">
                </div>
                <button type="submit" class="bg-blue-600 text-white px-4 py-2 rounded">Send message</button>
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
    // (When we add Laravel Reverb in Sprint 3, this timer is replaced by a live listener.)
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
