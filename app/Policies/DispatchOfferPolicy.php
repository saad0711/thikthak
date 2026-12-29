<?php

namespace App\Policies;

use App\Models\DispatchOffer;
use App\Models\User;

/**
 * F6: only the provider an instant-job offer was sent to can answer it.
 */
class DispatchOfferPolicy
{
    public function respond(User $user, DispatchOffer $offer): bool
    {
        return $user->isProvider() && $offer->provider_profile_id === $user->providerProfile?->id;
    }
}
