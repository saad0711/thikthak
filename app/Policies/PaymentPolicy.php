<?php

namespace App\Policies;

use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Models\Booking;
use App\Models\Payment;
use App\Models\User;
use Illuminate\Auth\Access\Response;

/**
 * F8: who may pay, see a payment and its receipt, confirm cash and refund.
 */
class PaymentPolicy
{
    /**
     * The customer and the provider of the booking, and admins.
     */
    public function view(User $user, Payment $payment): bool
    {
        return $user->isAdmin()
            || $payment->customer_id === $user->id
            || ($user->isProvider() && $payment->provider_profile_id === $user->providerProfile?->id);
    }

    /**
     * Paying for a booking: its customer, once the job is done and not yet paid.
     */
    public function create(User $user, Booking $booking): Response
    {
        if (! $user->isCustomer() || $booking->customer_id !== $user->id) {
            return Response::deny('This is not your booking.');
        }

        return $booking->canBePaid()
            ? Response::allow()
            : Response::deny('You can pay once the provider marks the job done, and only once.');
    }

    /**
     * Business rule: cash counts as paid only when the booked provider confirms it.
     */
    public function confirmCash(User $user, Payment $payment): bool
    {
        return $user->isProvider()
            && $payment->provider_profile_id === $user->providerProfile?->id
            && $payment->method === PaymentMethod::Cash
            && $payment->status === PaymentStatus::Pending;
    }

    public function refund(User $user, Payment $payment): bool
    {
        // A ৳0 payment (F9, covered by a promo code) has nothing to give back.
        return $user->isAdmin() && $payment->status === PaymentStatus::Paid && (float) $payment->amount > 0;
    }
}
