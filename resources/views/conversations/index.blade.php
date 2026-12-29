@extends('layouts.app')

@section('title', 'Messages')

@section('content')
<div class="mx-auto max-w-3xl space-y-4">

    <h1 class="page-title">Messages</h1>

    @if ($conversations->isEmpty())
        <div class="card text-stone-600">
            You have no conversations yet. Open a service request and choose "Message" to start one.
        </div>
    @else
        <ul class="card divide-y divide-stone-100 p-0">
            @foreach ($conversations as $conversation)
                <li>
                    <a href="{{ route('conversations.show', $conversation) }}" class="block p-4 hover:bg-stone-50">
                        <div class="flex items-center justify-between gap-3">
                            <p class="font-medium">{{ $conversation->otherParty($me)->name }}</p>
                            <p class="text-xs text-stone-500">{{ $conversation->updated_at->diffForHumans() }}</p>
                        </div>
                        <p class="text-sm text-stone-600">About: {{ $conversation->serviceRequest->title }}</p>
                        <div class="flex items-center justify-between gap-3">
                            <p class="text-sm text-stone-800 truncate">{{ $conversation->previewText() }}</p>
                            @if ($conversation->unread_count > 0)
                                <span class="text-xs bg-teal-700 text-white rounded-full px-2 py-0.5 whitespace-nowrap">{{ $conversation->unread_count }} new</span>
                            @endif
                        </div>
                    </a>
                </li>
            @endforeach
        </ul>
    @endif

</div>
@endsection
