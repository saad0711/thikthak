<?php

namespace App\Policies;

use App\Models\Booking;
use App\Models\Dispute;
use App\Models\User;
use Illuminate\Auth\Access\Response;

/**
 * F19 authorization rules for viewing, opening, adding evidence to, and resolving disputes.
 */
class DisputePolicy
{
    public function view(User $user, Dispute $dispute): bool
    {
        return $user->isAdmin() || $dispute->isParticipant($user);
    }

    public function create(User $user, Booking $booking): Response
    {
        $problem = $booking->disputeProblemFor($user);

        return $problem === null ? Response::allow() : Response::deny($problem->getMessage());
    }

    public function addEvidence(User $user, Dispute $dispute): Response
    {
        if (! $dispute->isParticipant($user) && ! $user->isAdmin()) {
            return Response::deny('Only parties involved in this dispute can upload evidence.');
        }

        if (! $dispute->isActive()) {
            return Response::deny('Evidence can no longer be added to a closed dispute.');
        }

        return Response::allow();
    }

    public function review(User $user, Dispute $dispute): Response
    {
        if (! $user->isAdmin()) {
            return Response::deny('Only admins can review disputes.');
        }

        return $dispute->isActive()
            ? Response::allow()
            : Response::deny('This dispute has already been closed.');
    }
}
