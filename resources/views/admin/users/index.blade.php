@extends('layouts.app')

@section('title', 'Users')

{{-- F20: find users to moderate. --}}
@section('content')
    <div class="flex flex-wrap items-end justify-between gap-4">
        <div>
            <h1 class="page-title">Users</h1>
            <p class="mt-1 text-sm text-stone-600">Suspend or ban accounts that break the rules. Every action is logged.</p>
        </div>
        <a href="{{ route('admin.moderation.index') }}" class="btn-secondary">Moderation log</a>
    </div>

    <form method="GET" action="{{ route('admin.users.index') }}" class="card mt-6 flex flex-wrap items-end gap-3 p-4">
        <div class="min-w-0 flex-1">
            <label for="q" class="label">Search</label>
            <input id="q" name="q" type="search" class="input" placeholder="Name, email or phone" value="{{ $filters['q'] ?? '' }}">
        </div>
        <div>
            <label for="role" class="label">Role</label>
            <select id="role" name="role" class="input">
                <option value="">All</option>
                @foreach (\App\Enums\UserRole::cases() as $role)
                    <option value="{{ $role->value }}" @selected(($filters['role'] ?? '') === $role->value)>{{ ucfirst($role->value) }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <label for="status" class="label">Status</label>
            <select id="status" name="status" class="input">
                <option value="">All</option>
                <option value="active" @selected(($filters['status'] ?? '') === 'active')>Active</option>
                <option value="suspended" @selected(($filters['status'] ?? '') === 'suspended')>Suspended or banned</option>
            </select>
        </div>
        <button type="submit" class="btn-primary">Search</button>
    </form>

    <div class="card mt-4 overflow-x-auto p-0">
        <table class="w-full min-w-[640px] text-sm">
            <thead class="bg-stone-50 text-left text-xs uppercase tracking-wide text-stone-500">
                <tr>
                    <th class="px-4 py-3 font-medium">User</th>
                    <th class="px-4 py-3 font-medium">Role</th>
                    <th class="px-4 py-3 font-medium">Status</th>
                    <th class="px-4 py-3 font-medium">Joined</th>
                    <th class="px-4 py-3"></th>
                </tr>
            </thead>
            <tbody class="divide-y divide-stone-100">
                @forelse ($users as $user)
                    <tr>
                        <td class="px-4 py-3">
                            <span class="font-medium">{{ $user->name }}</span>
                            <span class="block text-xs text-stone-500">{{ $user->email }}</span>
                        </td>
                        <td class="px-4 py-3 text-stone-600">{{ ucfirst($user->role->value) }}</td>
                        <td class="px-4 py-3">
                            <span class="inline-flex rounded-full px-2.5 py-0.5 text-xs font-medium {{ $user->accountStatusClasses() }}">{{ $user->accountStatusLabel() }}</span>
                        </td>
                        <td class="whitespace-nowrap px-4 py-3 text-stone-600">{{ $user->created_at->format('j M Y') }}</td>
                        <td class="px-4 py-3 text-right">
                            @unless ($user->isAdmin())
                                <a href="{{ route('admin.users.show', $user) }}" class="link">Moderate</a>
                            @endunless
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="px-4 py-8 text-center text-stone-600">No users match.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div class="mt-6">{{ $users->links() }}</div>
@endsection
