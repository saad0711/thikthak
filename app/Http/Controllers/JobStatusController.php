<?php

namespace App\Http\Controllers;

use App\Enums\BookingStatus;
use App\Http\Requests\UpdateJobStatusRequest;
use App\Models\Booking;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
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

        if ($status === BookingStatus::InProgress && ($problem = $this->startCodeProblem($booking, $request->validated('start_code')))) {
            return back()->withErrors(['start_code' => $problem]);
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

    /**
     * What is wrong with the start code, or null if it is right.
     *
     * Business rule: a few tries per booking, then a wait, so the code can't be
     * guessed. The try is counted before the code is checked, so sending many
     * at the same moment doesn't get round the limit.
     */
    private function startCodeProblem(Booking $booking, string $code): ?string
    {
        $key = 'start-code:'.$booking->id;

        if (RateLimiter::hit($key, Booking::START_CODE_WAIT_MINUTES * 60) > Booking::START_CODE_TRIES) {
            $minutes = max(1, (int) ceil(RateLimiter::availableIn($key) / 60));

            return 'Too many wrong start codes. Try again in '.$minutes.' '.str('minute')->plural($minutes).'.';
        }

        if (! $booking->startCodeMatches($code)) {
            return 'That start code is not right. Ask the customer for the 4-digit code on their booking page.';
        }

        RateLimiter::clear($key);

        return null;
    }

    private function ensureItsProvider(Request $request, Booking $booking): void
    {
        abort_unless($booking->provider_profile_id === $request->user()->providerProfile?->id, 403);
    }
}
