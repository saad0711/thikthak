@extends('layouts.app')

@section('title', 'Messages - ThikThak')

@section('content')
<div class="max-w-3xl mx-auto py-8 px-4 space-y-4">

    <h1 class="text-2xl font-bold">Messages</h1>

    @if ($conversations->isEmpty())
        <div class="bg-white p-5 rounded shadow text-gray-600">
            You have no conversations yet. Open a service request and choose "Message" to start one.
        </div>
    @else
        <ul class="bg-white rounded shadow divide-y">
            @foreach ($conversations as $conversation)
                <li>
                    <a href="{{ route('conversations.show', $conversation) }}" class="block p-4 hover:bg-gray-50">
                        <div class="flex items-center justify-between gap-3">
                            <p class="font-medium">{{ $conversation->otherParty($me)->name }}</p>
                            <p class="text-xs text-gray-500">{{ $conversation->updated_at->diffForHumans() }}</p>
                        </div>
                        <p class="text-sm text-gray-600">About: {{ $conversation->serviceRequest->title }}</p>
                        <div class="flex items-center justify-between gap-3">
                            <p class="text-sm text-gray-800 truncate">{{ $conversation->previewText() }}</p>
                            @if ($conversation->unread_count > 0)
                                <span class="text-xs bg-blue-600 text-white rounded-full px-2 py-0.5 whitespace-nowrap">{{ $conversation->unread_count }} new</span>
                            @endif
                        </div>
                    </a>
                </li>
            @endforeach
        </ul>
    @endif

</div>
@endsection
