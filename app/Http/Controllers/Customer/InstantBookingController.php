<?php

namespace App\Http\Controllers\Customer;

use App\Enums\DispatchOfferStatus;
use App\Enums\ServiceRequestStatus;
use App\Exceptions\NoProviderAvailable;
use App\Http\Controllers\Controller;
use App\Http\Requests\Instant\StoreInstantRequest;
use App\Models\Service;
use App\Models\ServiceRequest;
use App\Services\InstantDispatcher;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use LogicException;

/**
 * F6, customer side: ask for help now, watch the job go out to nearby
 * providers, and cancel before anyone accepts.
 * Routes are limited to customers by the `role:customer` middleware.
 */
class InstantBookingController extends Controller
{
    public function __construct(
        private readonly InstantDispatcher $dispatcher,
    ) {}

    public function create(Request $request): View
    {
        $services = Service::query()->available()->with('category')->orderBy('name')->get()
            ->groupBy(fn (Service $service) => $service->category->name)
            ->sortKeys();

        return view('instant.create', [
            'servicesByCategory' => $services,
            'areas' => array_keys(config('thikthak.areas')),
            'selectedService' => $request->integer('service') ?: null,
            'defaultArea' => $request->user()->area,
        ]);
    }

    public function store(StoreInstantRequest $request): RedirectResponse
    {
        try {
            $serviceRequest = $this->dispatcher->start(
                $request->user(),
                $request->service(),
                $request->safe()->only(['description', 'area_name']),
            );
        } catch (NoProviderAvailable $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        $page = redirect()->route('instant.show', $serviceRequest);

        return $serviceRequest->wasRecentlyCreated
            ? $page
            : $page->with('status', 'You already have this urgent job open, so we didn\'t send it twice.');
    }

    /**
     * The waiting page. Opening it also moves the job on to the next batch
     * when the current one's time is up.
     */
    public function show(ServiceRequest $serviceRequest): View|RedirectResponse
    {
        Gate::authorize('view', $serviceRequest);
        abort_unless($serviceRequest->isInstant(), 404);

        $this->dispatcher->advance($serviceRequest);

        if ($serviceRequest->status === ServiceRequestStatus::Assigned && $serviceRequest->booking) {
            $booking = $serviceRequest->booking->load('providerProfile.user');

            return redirect()->route('bookings.show', $booking)
                ->with('status', $booking->providerProfile->user->name.' accepted your job and is on the way.');
        }

        $offers = $serviceRequest->dispatchOffers()->get();
        $attempt = (int) $offers->max('attempt_number');
        $current = $offers->where('attempt_number', $attempt);

        return view('instant.show', [
            'serviceRequest' => $serviceRequest->load('service'),
            'attempt' => $attempt,
            'offeredNow' => $current->where('status', DispatchOfferStatus::Pending)->count(),
            'offeredTotal' => $offers->count(),
            'farthestKm' => (float) $current->max('distance_km'),
            'expiresAt' => $current->max('expires_at'),
        ]);
    }

    public function cancel(ServiceRequest $serviceRequest): RedirectResponse
    {
        abort_unless($serviceRequest->isInstant(), 404);
        // Business rule: only until a provider accepts (an Assigned request can't be cancelled here).
        Gate::authorize('cancel', $serviceRequest);

        try {
            $this->dispatcher->cancel($serviceRequest);
        } catch (LogicException $e) {
            return redirect()->route('instant.show', $serviceRequest)->with('error', $e->getMessage());
        }

        return redirect()->route('instant.show', $serviceRequest)->with('status', 'Your instant job is cancelled. No provider will be sent.');
    }
}
