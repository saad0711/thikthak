<?php

namespace App\Http\Controllers\Admin;

use App\Enums\UserRole;
use App\Exceptions\ModerationNotAllowed;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ModerateUserRequest;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * F20 User Moderation: find a user, see their moderation history, and
 * suspend, ban or reinstate them with a reason.
 */
class UserController extends Controller
{
    public function index(Request $request): View
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'role' => ['nullable', Rule::enum(UserRole::class)],
            'status' => ['nullable', Rule::in(['active', 'suspended'])],
        ]);

        $users = User::query()
            ->when($filters['q'] ?? null, fn (Builder $query, string $q) => $query->where(fn (Builder $inner) => $inner
                ->where('name', 'like', "%{$q}%")
                ->orWhere('email', 'like', "%{$q}%")
                ->orWhere('phone', 'like', "%{$q}%")))
            ->when($filters['role'] ?? null, fn (Builder $query, string $role) => $query->where('role', $role))
            ->when(($filters['status'] ?? null) === 'suspended', fn (Builder $query) => $query->suspended())
            ->when(($filters['status'] ?? null) === 'active', fn (Builder $query) => $query->notSuspended()->where('is_active', true))
            ->orderBy('name')
            ->paginate(20)
            ->withQueryString();

        return view('admin.users.index', ['users' => $users, 'filters' => $filters]);
    }

    public function show(User $user): View
    {
        return view('admin.users.show', [
            'user' => $user->load(['moderationActions.admin', 'providerProfile']),
            'suspensionDays' => ModerateUserRequest::SUSPENSION_DAYS,
        ]);
    }

    public function moderate(ModerateUserRequest $request, User $user): RedirectResponse
    {
        try {
            $log = $request->user()->moderateUser($user, $request->action(), $request->validated('reason'), $request->integer('days') ?: null);
        } catch (ModerationNotAllowed $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect()->route('admin.users.show', $user)
            ->with('status', $user->name.': '.lcfirst($log->summary()).'. The action is in the moderation log.');
    }
}
