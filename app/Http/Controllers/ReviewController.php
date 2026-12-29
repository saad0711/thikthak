<?php

namespace App\Http\Controllers;

use App\Http\Requests\ReplyToReviewRequest;
use App\Http\Requests\ReportReviewRequest;
use App\Http\Requests\StoreReviewRequest;
use App\Models\Booking;
use App\Models\Review;
use App\Services\NotificationDispatcher;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;

/**
 * F10 Ratings & Reviews: the customer reviews a completed, paid booking once,
 * and the provider can reply once. Other users can report a review.
 */
class ReviewController extends Controller
{
    public function store(StoreReviewRequest $request, Booking $booking): RedirectResponse
    {
        abort_unless($booking->customer_id === $request->user()->id, 403);

        if ($booking->review()->exists()) {
            return back()->with('error', 'You have already reviewed this booking.');
        }

        abort_unless($booking->canBeReviewed(), 403, 'You can review a booking once the job is done, confirmed and paid.');

        DB::transaction(function () use ($request, $booking) {
            $review = $booking->review()->create([
                ...$request->safe()->except('photos'),
                'customer_id' => $booking->customer_id,
                'provider_profile_id' => $booking->provider_profile_id,
            ]);

            foreach (array_values($request->file('photos', [])) as $index => $file) {
                $review->photos()->create([
                    'path' => $file->store("reviews/{$review->id}", 'public'),
                    'sort_order' => $index + 1,
                ]);
            }
        });

        app(NotificationDispatcher::class)->send(
            $booking->providerProfile->user,
            'review.received',
            $request->user()->name.' reviewed your '.$booking->serviceRequest->service->name.' job. You can reply once.',
            route('providers.show', $booking->provider_profile_id, false).'#reviews',
        );

        return redirect()->route('bookings.show', $booking)->with('status', 'Thanks, your review is posted.');
    }

    public function reply(ReplyToReviewRequest $request, Review $review): RedirectResponse
    {
        abort_unless($review->canBeRepliedToBy($request->user()->providerProfile), 403, 'You can reply once to reviews of your own work.');

        $review->reply($request->validated('provider_reply'));

        return redirect()->to(route('providers.show', $review->provider_profile_id).'#reviews')
            ->with('status', 'Your reply is posted.');
    }

    /**
     * Report a review to the admins, once per user.
     */
    public function report(ReportReviewRequest $request, Review $review): RedirectResponse
    {
        $report = $review->reports()->createOrFirst(
            ['user_id' => $request->user()->id],
            ['reason' => $request->validated('reason')],
        );

        $page = redirect()->to(route('providers.show', $review->provider_profile_id).'#reviews');

        return $report->wasRecentlyCreated
            ? $page->with('status', 'Thanks, an admin will look at this review.')
            : $page->with('error', 'You have already reported this review.');
    }
}
