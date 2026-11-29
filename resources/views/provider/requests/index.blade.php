@extends('layouts.app')

@section('title', 'Available requests')

@section('content')
    <div class="space-y-6">
        <div>
            <h1 class="text-2xl font-bold">Available service requests</h1>
            <p class="mt-1 text-sm text-stone-600">Requests for services you offer. Your first response time is measured from when a request becomes available here.</p>
        </div>
        <div class="space-y-4">
            @forelse ($responses as $response)
                <article class="rounded-xl border bg-white p-5 shadow-sm">
                    <div class="flex flex-wrap items-start justify-between gap-4">
                        <div><h2 class="font-semibold">{{ $response->serviceRequest->title }}</h2><p class="mt-1 text-sm text-stone-600">{{ $response->serviceRequest->service->name }} · {{ $response->serviceRequest->area_name }}</p></div>
                        @if ($response->first_responded_at)
                            <span class="rounded-full bg-emerald-100 px-3 py-1 text-sm font-medium text-emerald-800">Response recorded</span>
                        @else
                            <form method="POST" action="{{ route('provider.requests.respond', $response->serviceRequest) }}">@csrf<button class="btn-primary">Respond</button></form>
                        @endif
                    </div>
                    <p class="mt-3 whitespace-pre-line text-sm">{{ $response->serviceRequest->description }}</p>
                </article>
            @empty
                <p class="rounded-xl border bg-white p-6 text-stone-600">There are no open requests for your services.</p>
            @endforelse
        </div>
        {{ $responses->links() }}
    </div>
@endsection
