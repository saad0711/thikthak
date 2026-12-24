@extends('layouts.app')

@section('title', 'Moderate '.$user->name)

{{-- F20: one user's moderation status, the actions an admin can take, and the history. --}}
@section('content')
    <nav class="text-sm text-stone-500">
        <a href="{{ route('admin.users.index') }}" class="hover:text-stone-800">Users</a> /
        <span class="text-stone-800">{{ $user->name }}</span>
    </nav>

    <div class="mt-3 flex flex-wrap items-start justify-between gap-4">
        <div>
            <h1 class="page-title">{{ $user->name }}</h1>
            <p class="mt-1 text-sm text-stone-600">
                {{ ucfirst($user->role->value) }} · {{ $user->email }}{{ $user->phone ? ' · '.$user->phone : '' }} · joined {{ $user->created_at->format('j M Y') }}
            </p>
        </div>
        <span class="inline-flex rounded-full px-3 py-1 text-sm font-medium {{ $user->accountStatusClasses() }}">{{ $user->accountStatusLabel() }}</span>
    </div>

    @if ($user->isSuspended())
        <p class="mt-4 rounded-lg bg-amber-50 px-4 py-3 text-sm text-amber-900">
            {{ $user->isBanned() ? 'Banned' : 'Suspended' }}. Reason: {{ rtrim($user->moderation_reason, '.') }}. They can't log in{{ $user->isProvider() ? ', be found or receive jobs' : '' }}.
        </p>
    @endif

    @if ($user->isAdmin())
        <p class="card mt-6 text-sm text-stone-600">Admins can't be suspended or banned from here.</p>
    @else
        @php($sent = old('action'))
        <div class="mt-6 grid gap-4 {{ $user->isSuspended() ? 'md:grid-cols-1' : 'md:grid-cols-2' }}">
            @if ($user->isSuspended())
                <form method="POST" action="{{ route('admin.users.moderate', $user) }}" class="card space-y-3">
                    @csrf
                    <input type="hidden" name="action" value="reinstate">
                    <h2 class="font-semibold">Reinstate</h2>
                    <p class="text-sm text-stone-600">Lift the {{ $user->isBanned() ? 'ban' : 'suspension' }} now.</p>
                    <div>
                        <label for="reason_reinstate" class="label">Reason</label>
                        <input id="reason_reinstate" name="reason" class="input" maxlength="500" required value="{{ $sent === 'reinstate' ? old('reason') : '' }}">
                        @if ($sent === 'reinstate') @error('reason') <p class="field-error">{{ $message }}</p> @enderror @endif
                    </div>
                    <button type="submit" class="btn-primary">Reinstate account</button>
                </form>
            @else
                <form method="POST" action="{{ route('admin.users.moderate', $user) }}" class="card space-y-3">
                    @csrf
                    <input type="hidden" name="action" value="suspend">
                    <h2 class="font-semibold">Suspend</h2>
                    <p class="text-sm text-stone-600">Blocks login{{ $user->isProvider() ? ' and new jobs' : '' }} until the date passes.</p>
                    <div>
                        <label for="days" class="label">For</label>
                        <select id="days" name="days" class="input">
                            @foreach ($suspensionDays as $days)
                                <option value="{{ $days }}" @selected((int) old('days', 7) === $days)>{{ $days }} {{ Str::plural('day', $days) }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label for="reason_suspend" class="label">Reason</label>
                        <input id="reason_suspend" name="reason" class="input" maxlength="500" required value="{{ $sent === 'suspend' ? old('reason') : '' }}">
                        @if ($sent === 'suspend') @error('reason') <p class="field-error">{{ $message }}</p> @enderror @endif
                    </div>
                    <button type="submit" class="btn-secondary">Suspend account</button>
                </form>

                <form method="POST" action="{{ route('admin.users.moderate', $user) }}" class="card space-y-3 border-rose-200">
                    @csrf
                    <input type="hidden" name="action" value="ban">
                    <h2 class="font-semibold text-rose-900">Ban</h2>
                    <p class="text-sm text-stone-600">Blocks the account for good, until an admin reinstates it.{{ $user->isProvider() ? ' Their jobs that haven\'t started are cancelled, and those customers are told.' : '' }}</p>
                    <div>
                        <label for="reason_ban" class="label">Reason</label>
                        <input id="reason_ban" name="reason" class="input" maxlength="500" required value="{{ $sent === 'ban' ? old('reason') : '' }}">
                        @if ($sent === 'ban') @error('reason') <p class="field-error">{{ $message }}</p> @enderror @endif
                    </div>
                    <button type="submit" class="btn-danger">Ban account</button>
                </form>
            @endif
        </div>
    @endif

    <section class="card mt-6">
        <h2 class="font-semibold">Moderation history</h2>
        <ul class="mt-3 divide-y divide-stone-100 text-sm">
            @forelse ($user->moderationActions as $action)
                <li class="flex flex-wrap items-start justify-between gap-2 py-3">
                    <div class="min-w-0">
                        <span class="inline-flex rounded-full px-2.5 py-0.5 text-xs font-medium {{ $action->action->badgeClasses() }}">{{ $action->action->label() }}</span>
                        <span class="ml-1 text-stone-700">{{ $action->summary() }}</span>
                        <p class="mt-1 text-stone-600">"{{ $action->reason }}"</p>
                    </div>
                    <p class="text-right text-xs text-stone-500">
                        by {{ $action->admin?->name ?? 'a removed admin' }}<br>{{ $action->created_at->format('j M Y, g:i a') }}
                    </p>
                </li>
            @empty
                <li class="py-3 text-stone-600">No moderation actions yet.</li>
            @endforelse
        </ul>
    </section>
@endsection
