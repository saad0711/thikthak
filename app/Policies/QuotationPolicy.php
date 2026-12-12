<?php

namespace App\Policies;

use App\Models\Quotation;
use App\Models\ServiceRequest;
use App\Models\User;
use Illuminate\Auth\Access\Response;

/**
 * F5 authorization rules for creating, revising, withdrawing, accepting and rejecting quotations.
 */
class QuotationPolicy
{
    public function view(User $user, Quotation $quotation): bool
    {
        return $this->ownsAsProvider($user, $quotation)
            || $this->ownsRequestAsCustomer($user, $quotation);
    }

    public function create(User $user, ServiceRequest $serviceRequest): Response
    {
        $profile = $user->providerProfile;

        if (! $user->isProvider() || ! $profile || ! $profile->isVerified()) {
            return Response::deny('Only verified providers can submit quotations.');
        }

        if (! $serviceRequest->canAcceptQuotes()) {
            return Response::deny('This service request is no longer accepting quotations.');
        }

        if ($profile->hasActiveQuoteFor($serviceRequest)) {
            return Response::deny('You already have an active quotation for this request.');
        }

        return Response::allow();
    }

    public function update(User $user, Quotation $quotation): Response
    {
        if (! $this->ownsAsProvider($user, $quotation)) {
            return Response::deny('You can only revise your own quotations.');
        }

        if (! $user->providerProfile?->isVerified()) {
            return Response::deny('Only verified providers can revise quotations.');
        }

        return $quotation->canBeRevised()
            ? Response::allow()
            : Response::deny('Only active, non-expired quotations on open or quoted requests can be revised.');
    }

    public function withdraw(User $user, Quotation $quotation): Response
    {
        if (! $this->ownsAsProvider($user, $quotation)) {
            return Response::deny('You can only withdraw your own quotations.');
        }

        return $quotation->canBeWithdrawn()
            ? Response::allow()
            : Response::deny('This quotation can no longer be withdrawn.');
    }

    public function accept(User $user, Quotation $quotation): Response
    {
        if (! $this->ownsRequestAsCustomer($user, $quotation)) {
            return Response::deny('This is not your service request.');
        }

        return $quotation->canBeAccepted()
            ? Response::allow()
            : Response::deny('This quotation is expired or no longer eligible to be accepted.');
    }

    public function reject(User $user, Quotation $quotation): Response
    {
        if (! $this->ownsRequestAsCustomer($user, $quotation)) {
            return Response::deny('This is not your service request.');
        }

        return $quotation->canBeRejected()
            ? Response::allow()
            : Response::deny('This quotation can no longer be rejected.');
    }

    private function ownsAsProvider(User $user, Quotation $quotation): bool
    {
        return $user->isProvider()
            && $user->providerProfile !== null
            && (int) $quotation->provider_profile_id === (int) $user->providerProfile->id;
    }

    private function ownsRequestAsCustomer(User $user, Quotation $quotation): bool
    {
        return $user->isCustomer()
            && (int) $quotation->serviceRequest->customer_id === (int) $user->id;
    }
}
