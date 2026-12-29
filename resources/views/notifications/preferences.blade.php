@extends('layouts.app')

@section('title', 'Notification settings')

{{-- F11: choose the channels. --}}
@section('content')
    <div class="mx-auto max-w-2xl">
        <nav class="text-sm text-stone-500"><a href="{{ route('notifications.index') }}" class="hover:text-stone-800">Notifications</a> / <span class="text-stone-800">Settings</span></nav>
        <h1 class="page-title mt-3">Notification settings</h1>

        <form method="POST" action="{{ route('notification-preferences.update') }}" class="card mt-6 space-y-5 text-sm">
            @csrf
            @method('PUT')

            <label class="flex items-start gap-3">
                <input type="hidden" name="in_app" value="0">
                <input type="checkbox" name="in_app" value="1" class="mt-0.5 size-4 accent-teal-700" @checked($preferences['in_app'])>
                <span><span class="font-medium">In the app</span><span class="mt-0.5 block text-stone-600">Every update, in your notification center.</span></span>
            </label>
            @error('in_app') <p class="field-error">{{ $message }}</p> @enderror

            <label class="flex items-start gap-3">
                <input type="hidden" name="email" value="0">
                <input type="checkbox" name="email" value="1" class="mt-0.5 size-4 accent-teal-700" @checked($preferences['email'])>
                <span><span class="font-medium">By email</span><span class="mt-0.5 block text-stone-600">Only important updates: bookings, quotes, payments, payouts, verification and disputes.</span></span>
            </label>
            @error('email') <p class="field-error">{{ $message }}</p> @enderror

            <button type="submit" class="btn-primary">Save settings</button>
        </form>
    </div>
@endsection
