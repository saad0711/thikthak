@extends('layouts.app')

@section('content')
<div class="mx-auto max-w-2xl px-4 py-8">
    <h1 class="text-2xl font-semibold">Notification preferences</h1>
    <p class="mt-1 text-sm text-gray-600">Choose how ThikThak should notify you.</p>

    @if (session('status'))
        <p class="my-4 rounded bg-green-50 p-3 text-green-800">{{ session('status') }}</p>
    @endif

    <form method="POST" action="{{ route('notification-preferences.update') }}" class="mt-6 space-y-5 rounded-lg border bg-white p-6">
        @csrf
        @method('PUT')
        <label class="flex items-center gap-3">
            <input type="hidden" name="in_app" value="0">
            <input type="checkbox" name="in_app" value="1" @checked($preferences['in_app'])>
            <span><strong>In-app notifications</strong><br><span class="text-sm text-gray-600">Show updates in the ThikThak notification center.</span></span>
        </label>

        <label class="flex items-center gap-3">
            <input type="hidden" name="email" value="0">
            <input type="checkbox" name="email" value="1" @checked($preferences['email'])>
            <span><strong>Email notifications</strong><br><span class="text-sm text-gray-600">Send updates to your registered email address.</span></span>
        </label>

        @error('in_app') <p class="text-sm text-red-600">{{ $message }}</p> @enderror
        @error('email') <p class="text-sm text-red-600">{{ $message }}</p> @enderror
        <button class="rounded bg-blue-700 px-4 py-2 text-white">Save preferences</button>
    </form>
</div>
@endsection
