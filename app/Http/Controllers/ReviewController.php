<?php
namespace App\Http\Controllers;
use App\Http\Requests\ReplyToReviewRequest;
use App\Http\Requests\StoreReviewRequest;
use App\Models\Booking;
use App\Models\Review;
use Illuminate\Http\RedirectResponse;
class ReviewController extends Controller { public function store(StoreReviewRequest $request, Booking $booking): RedirectResponse { abort_unless($booking->customer_id === $request->user()->id && $booking->eligibleForReview(), 403); abort_if($booking->review()->exists(), 422, 'A review already exists for this booking.'); $booking->review()->create(array_merge($request->validated(), ['customer_id'=>$request->user()->id,'provider_profile_id'=>$booking->provider_profile_id])); return back()->with('success', 'Your review was submitted.'); } public function reply(ReplyToReviewRequest $request, Review $review): RedirectResponse { abort_unless($review->provider_profile_id === $request->user()->providerProfile?->id && ! $review->provider_reply, 403); $review->update(['provider_reply'=>$request->validated('provider_reply'),'replied_at'=>now()]); return back()->with('success', 'Reply posted.'); } }
