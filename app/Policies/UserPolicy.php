<?php

namespace App\Policies;

use App\Models\User;
use Illuminate\Auth\Access\Response;

/**
 * F20: who may moderate whom. Admins moderate customers and providers;
 * nobody can suspend or ban an admin from the app.
 */
class UserPolicy
{
    public function moderate(User $admin, User $target): Response
    {
        if (! $admin->isAdmin()) {
            return Response::deny('Only admins can moderate users.');
        }

        return $target->isAdmin()
            ? Response::deny('Admins can\'t be suspended or banned from here.')
            : Response::allow();
    }
}
