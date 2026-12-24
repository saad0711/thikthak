<?php

namespace App\Policies;

use App\Models\Booking;
use App\Models\ProviderProfile;
use App\Models\User;
use Illuminate\Auth\Access\Response;

/**
 * Who may book, see, move and cancel bookings (F7). Laravel finds this policy
 * automatically because it's named after the Booking model.
 */
class BookingPolicy
{
    /**
     * Booking a provider: customers only, and only providers taking bookings.
     */
    public function create(User $user, ProviderProfile $provider): Response
    {
        if (! $user->isCustomer()) {
            return Response::deny('Only customers can book providers.');
        }

        return $provider->acceptsBookings()
            ? Response::allow()
            : Response::deny('This provider is not taking bookings right now.');
    }

    /**
     * The customer who booked and the provider who was booked.
     */
    public function view(User $user, Booking $booking): bool
    {
        return $this->isItsCustomer($user, $booking) || $this->isItsProvider($user, $booking);
    }

    public function reschedule(User $user, Booking $booking): Response
    {
        if (! $this->isItsCustomer($user, $booking)) {
            return Response::deny('This is not your booking.');
        }

        if (! $booking->isUpcoming()) {
            return Response::deny('Only upcoming bookings can be rescheduled.');
        }

        return $booking->canBeRescheduled()
            ? Response::allow()
            : Response::deny('A booking can only be moved until '.Booking::freeCancellationHours().' hours before it starts. You can still cancel it.');
    }

    /**
     * Either side can cancel an upcoming booking, and the customer also after a no-show.
     */
    public function cancel(User $user, Booking $booking): Response
    {
        if (! $this->isItsCustomer($user, $booking) && ! $this->isItsProvider($user, $booking)) {
            return Response::deny('This is not your booking.');
        }

        return $booking->canBeCancelledBy($user->role)
            ? Response::allow()
            : Response::deny('This booking can no longer be cancelled.');
    }

    /**
     * The booked provider marks the job done once its start time has come (F8 then lets the customer pay).
     */
    public function complete(User $user, Booking $booking): bool
    {
        return $this->isItsProvider($user, $booking) && $booking->canBeCompleted();
    }

    public function bookAgain(User $user, Booking $booking): bool
    {
        return $this->isItsCustomer($user, $booking);
    }

    private function isItsCustomer(User $user, Booking $booking): bool
    {
        return $user->isCustomer() && $booking->customer_id === $user->id;
    }

    private function isItsProvider(User $user, Booking $booking): bool
    {
        return $user->isProvider() && $booking->provider_profile_id === $user->providerProfile?->id;
    }
}
