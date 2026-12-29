<?php

namespace App\Http\Controllers\Provider;

use App\Enums\DispatchOfferStatus;
use App\Exceptions\OfferUnavailable;
use App\Http\Controllers\Controller;
use App\Models\DispatchOffer;
use App\Services\InstantDispatcher;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/**
 * F6, provider side: urgent jobs offered to you. The first provider to
 * accept gets the job. Routes are limited to providers by `role:provider`.
 */
class InstantJobController extends Controller
{
    public function __construct(
        private readonly InstantDispatcher $dispatcher,
    ) {}

    public function index(Request $request): View
    {
        $profile = $request->user()->providerProfile;

        // Offers whose time ran out move their jobs on to the next providers.
        $profile->dispatchOffers()->pending()->where('expires_at', '<=', now())
            ->with('serviceRequest')->get()
            ->each(fn (DispatchOffer $offer) => $this->dispatcher->advance($offer->serviceRequest));

        return view('provider.instant.index', [
            'profile' => $profile,
            'live' => $profile->dispatchOffers()->live()
                ->with(['serviceRequest.service', 'serviceRequest.customer'])
                ->orderBy('expires_at')->get(),
            'recent' => $profile->dispatchOffers()
                ->where('status', '!=', DispatchOfferStatus::Pending->value)
                ->with(['serviceRequest.service', 'booking'])
                ->latest('updated_at')->take(10)->get(),
        ]);
    }

    public function accept(DispatchOffer $dispatchOffer): RedirectResponse
    {
        Gate::authorize('respond', $dispatchOffer);

        try {
            $booking = $dispatchOffer->accept();
        } catch (OfferUnavailable $e) {
            // They can't take it, so don't keep the customer waiting for their answer.
            if ($e->providerIsBusy) {
                $dispatchOffer->release();
                $this->dispatcher->advance($dispatchOffer->serviceRequest);
            }

            return redirect()->route('provider.instant.index')->with('error', $e->getMessage());
        }

        return redirect()->route('provider.bookings.index')
            ->with('status', 'The job is yours. Please be at the customer\'s place by '.$booking->scheduled_start->format('g:i a').'.');
    }

    public function decline(DispatchOffer $dispatchOffer): RedirectResponse
    {
        Gate::authorize('respond', $dispatchOffer);

        $dispatchOffer->decline();
        // If everyone in this batch has said no, the next batch goes out now.
        $this->dispatcher->advance($dispatchOffer->serviceRequest);

        return redirect()->route('provider.instant.index')->with('status', 'Offer declined.');
    }
}
