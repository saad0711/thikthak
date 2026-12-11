<?php

namespace App\Http\Controllers;

use App\Enums\BookingStatus;
use App\Http\Requests\UpdateJobStatusRequest;
use App\Models\Booking;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use LogicException;

/**
 * F15 Job Status Tracking.
 *
 * The provider moves the job forward one step at a time from their booking page.
 * Starting the job needs the customer's 4-digit start code. The customer follows
 * the timeline on their own booking page and confirms the job is done.
 */
class JobStatusController extends Controller
{
    /**
     * The provider's page for one job: details, timeline and the next step.
     */
    public function show(Request $request, Booking $booking): View
    {
        $this->ensureItsProvider($request, $booking);

        return view('provider.bookings.show', [
            'booking' => $booking->load(['serviceRequest.service', 'serviceRequest.customer', 'statusUpdates', 'payments']),
        ]);
    }

    public function update(UpdateJobStatusRequest $request, Booking $booking): RedirectResponse
    {
        $this->ensureItsProvider($request, $booking);

        $status = BookingStatus::from($request->validated('status'));

        if ($status !== $booking->nextJobStatus()) {
            return back()->with('error', 'The job can only move to the next step.');
        }

        if ($status === BookingStatus::InProgress && ! $booking->startCodeMatches($request->validated('start_code'))) {
            return back()->withErrors(['start_code' => 'That start code is not right. Ask the customer for the 4-digit code on their booking page.']);
        }

        try {
            $booking->advanceTo($status, $request->validated('note'));
        } catch (LogicException $exception) {
            return back()->with('error', $exception->getMessage());
        }

        $message = $status === BookingStatus::Completed
            ? 'Marked as done. The customer can now pay '.$booking->payableLabel().'.'
            : 'Status updated to '.$status->label().'.';

        return redirect()->route('provider.bookings.show', $booking)->with('status', $message);
    }

    /**
     * The customer confirms the job is done.
     */
    public function confirm(Request $request, Booking $booking): RedirectResponse
    {
        abort_unless($booking->customer_id === $request->user()->id, 403);

        if (! $booking->awaitsCustomerConfirmation()) {
            return back()->with('error', 'Only a completed job can be confirmed, and only once.');
        }

        $booking->confirmCompletion();

        return back()->with('status', 'Thanks for confirming the job is done.');
    }

    private function ensureItsProvider(Request $request, Booking $booking): void
    {
        abort_unless($booking->provider_profile_id === $request->user()->providerProfile?->id, 403);
    }
}
