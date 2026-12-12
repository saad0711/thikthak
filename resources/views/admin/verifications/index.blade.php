@extends('layouts.app')

@section('title', 'Verification queue')

@section('content')
    <div class="space-y-6">
        <div><h1 class="text-2xl font-bold">Provider verification queue</h1><p class="mt-1 text-sm text-stone-600">Pending requests, oldest first.</p></div>
        <div class="overflow-hidden rounded-xl border bg-white shadow-sm">
            <table class="min-w-full divide-y divide-stone-200 text-sm">
                <thead class="bg-stone-50 text-left text-stone-600"><tr><th class="px-4 py-3">Provider</th><th class="px-4 py-3">Submitted</th><th class="px-4 py-3"></th></tr></thead>
                <tbody class="divide-y divide-stone-100">
                    @forelse ($requests as $request)
                        <tr><td class="px-4 py-3">{{ $request->providerProfile->user->name }}</td><td class="px-4 py-3">{{ $request->created_at->format('d M Y, h:i A') }}</td><td class="px-4 py-3 text-right"><a class="text-teal-700 underline" href="{{ route('admin.verifications.show', $request) }}">Review</a></td></tr>
                    @empty
                        <tr><td colspan="3" class="px-4 py-6 text-center text-stone-500">No pending verification requests.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        {{ $requests->links() }}
    </div>
@endsection
