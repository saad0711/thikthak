<?php

namespace App\Http\Controllers\Customer;

use App\Http\Controllers\Controller;
use App\Models\Quotation;
use App\Models\ServiceRequest;
use App\Services\NotificationDispatcher;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;

/**
 * F5: Customers review, accept (creating a Booking) or reject quotations on their requests.
 */
class QuotationController extends Controller
{
    public function accept(ServiceRequest $serviceRequest, Quotation $quotation): RedirectResponse
    {
        abort_unless((int) $quotation->service_request_id === (int) $serviceRequest->id, 404);
        Gate::authorize('accept', $quotation);

        $booking = $quotation->accept();

        app(NotificationDispatcher::class)->send(
            $booking->providerProfile->user,
            'quotation.accepted',
            $booking->customer->name.' accepted your '.$booking->priceLabel().' quote for "'.$serviceRequest->title.'".',
            route('provider.bookings.show', $booking, false),
        );

        return redirect()
            ->route('requests.show', $serviceRequest)
            ->with('status', "Quotation accepted ({$booking->payableLabel()})! Booking #{$booking->id} is confirmed and competing bids have been closed.");
    }

    public function reject(ServiceRequest $serviceRequest, Quotation $quotation): RedirectResponse
    {
        abort_unless((int) $quotation->service_request_id === (int) $serviceRequest->id, 404);
        Gate::authorize('reject', $quotation);

        $quotation->reject();

        return redirect()
            ->route('requests.show', $serviceRequest)
            ->with('status', 'Quotation rejected.');
    }
}
