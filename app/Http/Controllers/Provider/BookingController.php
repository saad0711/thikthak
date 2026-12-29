<?php

namespace App\Http\Controllers\Provider;

use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Http\Requests\Bookings\CancelBookingRequest;
use App\Models\Booking;
use App\Services\NotificationDispatcher;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use LogicException;

/**
 * F7, provider side: see the appointments customers booked, and cancel one if
 * you really must. Provider cancellations lower the reliability score.
 */
class BookingController extends Controller
{
    public function index(Request $request): View
    {
        $profile = $request->user()->providerProfile;
        $tab = $request->query('tab') === 'past' ? 'past' : 'upcoming';

        $bookings = $tab === 'past'
            ? $profile->bookings()->past()->orderByDesc('scheduled_start')
            : $profile->bookings()->upcoming()->orderBy('scheduled_start');

        return view('provider.bookings.index', [
            'tab' => $tab,
            'bookings' => $bookings->with(['serviceRequest.service', 'serviceRequest.customer', 'payments'])->paginate(10)->withQueryString(),
            'upcomingCount' => $profile->bookings()->upcoming()->count(),
            'pastCount' => $profile->bookings()->past()->count(),
            'reliability' => $profile->reliabilityScore(),
        ]);
    }

    /**
     * The job is done. The customer can now pay for it (F8).
     */
    public function complete(Booking $booking): RedirectResponse
    {
        Gate::authorize('complete', $booking);

        $booking->complete();

        return redirect()->route('provider.bookings.index', ['tab' => 'past'])
            ->with('status', 'Marked as done. The customer can now pay '.$booking->payableLabel().'.');
    }

    public function cancel(CancelBookingRequest $request, Booking $booking): RedirectResponse
    {
        try {
            $booking->cancel(UserRole::Provider, $request->validated('cancel_reason'));
        } catch (LogicException $e) {
            // The job started (or was cancelled) while this page was open.
            return back()->with('error', $e->getMessage());
        }

        app(NotificationDispatcher::class)->send(
            $booking->customer,
            'booking.cancelled',
            $request->user()->name.' cancelled your '.$booking->serviceRequest->service->name.' booking. You can book another provider.',
            route('bookings.show', $booking, false),
        );

        return redirect()->route('provider.bookings.index')
            ->with('status', 'The booking is cancelled and the customer\'s slot is released. This lowers your reliability score.');
    }
}
