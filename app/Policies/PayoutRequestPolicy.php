<?php

namespace App\Policies;

use App\Models\PayoutRequest;
use App\Models\User;

class PayoutRequestPolicy
{
    public function view(User $user, PayoutRequest $payoutRequest): bool
    {
        return $this->isAdministrator($user)
            || (int) $payoutRequest->providerProfile?->user_id === (int) $user->id;
    }

    public function approve(User $user, PayoutRequest $payoutRequest): bool
    {
        return $this->isAdministrator($user);
    }

    public function reject(User $user, PayoutRequest $payoutRequest): bool
    {
        return $this->isAdministrator($user);
    }

    public function markPaid(User $user, PayoutRequest $payoutRequest): bool
    {
        return $this->isAdministrator($user);
    }

    private function isAdministrator(User $user): bool
    {
        $role = $user->role;
        if (is_object($role) && isset($role->value)) {
            $role = $role->value;
        }

        return strtolower((string) $role) === 'admin';
    }
}
