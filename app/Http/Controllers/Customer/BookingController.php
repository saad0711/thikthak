<?php

namespace App\Http\Controllers\Customer;

use App\Enums\UserRole;
use App\Exceptions\SlotUnavailable;
use App\Http\Controllers\Controller;
use App\Http\Requests\Bookings\CancelBookingRequest;
use App\Http\Requests\Bookings\RescheduleBookingRequest;
use App\Http\Requests\Bookings\StoreBookingRequest;
use App\Models\Booking;
use App\Models\ProviderProfile;
use App\Models\Service;
use App\Models\ServiceRequest;
use App\Services\BookingScheduler;
use App\Services\NotificationDispatcher;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\View\View;
use LogicException;

/**
 * F7: customers book a provider's free slot, see their upcoming and past
 * bookings, reschedule, cancel and book again.
 * Routes are limited to customers by the `role:customer` middleware.
 */
class BookingController extends Controller
{
    public function __construct(
        private readonly BookingScheduler $scheduler,
    ) {}

    public function index(Request $request): View
    {
        $tab = $request->query('tab') === 'past' ? 'past' : 'upcoming';
        $mine = fn () => Booking::query()->forCustomer($request->user());

        $bookings = $tab === 'past'
            ? $mine()->past()->orderByDesc('scheduled_start')
            : $mine()->upcoming()->orderBy('scheduled_start');

        return view('bookings.index', [
            'tab' => $tab,
            'bookings' => $bookings->with(['serviceRequest.service', 'providerProfile.user'])->paginate(10)->withQueryString(),
            'upcomingCount' => $mine()->upcoming()->count(),
            'pastCount' => $mine()->past()->count(),
        ]);
    }

    /**
     * Step 1 picks the service and day (a GET form); step 2 picks the time and
     * describes the job. `again` pre-fills the form from an earlier booking.
     */
    public function create(Request $request, ProviderProfile $providerProfile): View
    {
        Gate::authorize('create', [Booking::class, $providerProfile]);

        $draft = $this->draftFrom($request) ?? new ServiceRequest(['area_name' => $request->user()->area]);
        $services = $providerProfile->services()->available()->orderBy('name')->get();
        $service = $services->firstWhere('id', $request->integer('service') ?: $draft->service_id) ?? $services->first();
        $date = $this->requestedDate($request);

        return view('bookings.create', [
            'provider' => $providerProfile->load('user'),
            'services' => $services,
            'service' => $service,
            'draft' => $draft,
            'date' => $date,
            'days' => $this->dayStrip($providerProfile),
            'slots' => $date ? $providerProfile->availableSlots($date) : [],
            'areas' => array_keys(config('thikthak.areas')),
        ]);
    }

    public function store(StoreBookingRequest $request, ProviderProfile $providerProfile): RedirectResponse
    {
        try {
            $booking = $this->scheduler->book(
                $request->user(),
                $providerProfile,
                Service::findOrFail($request->validated('service_id')),
                $request->startsAt(),
                $request->safe()->only(['description', 'area_name']),
            );
        } catch (SlotUnavailable $e) {
            return back()->withInput()->withErrors(['slot' => $e->getMessage()]);
        }

        app(NotificationDispatcher::class)->send(
            $providerProfile->user,
            'booking.created',
            $request->user()->name.' booked you for '.$booking->serviceRequest->service->name.' on '.$booking->scheduled_start->format('l, j F \a\t g:i a').'.',
            route('provider.bookings.show', $booking, false),
        );

        return redirect()->route('bookings.show', $booking)
            ->with('status', 'Booked! '.$providerProfile->user->name.' will see you on '.$booking->scheduled_start->format('l, j F \a\t g:i a').'.');
    }

    public function show(Booking $booking): View
    {
        Gate::authorize('view', $booking);

        return view('bookings.show', [
            'booking' => $booking->load(['serviceRequest.service.category', 'providerProfile.user', 'statusUpdates', 'review', 'promoRedemption.promoCode']),
        ]);
    }

    /**
     * The reschedule page: the same day strip and time picker, with this booking's own slot counted as free.
     */
    public function edit(Request $request, Booking $booking): View|RedirectResponse
    {
        $decision = Gate::inspect('reschedule', $booking);
        if ($decision->denied()) {
            return redirect()->route('bookings.show', $booking)->with('error', $decision->message());
        }

        $provider = $booking->providerProfile->load('user');
        $date = $this->requestedDate($request)
            ?? ($booking->isScheduled() ? CarbonImmutable::parse($booking->scheduled_start->toDateString()) : CarbonImmutable::today());

        return view('bookings.edit', [
            'booking' => $booking->load('serviceRequest.service'),
            'provider' => $provider,
            'date' => $date,
            'days' => $this->dayStrip($provider, $booking),
            'slots' => $provider->availableSlots($date, $booking),
        ]);
    }

    public function update(RescheduleBookingRequest $request, Booking $booking): RedirectResponse
    {
        $hadTime = $booking->isScheduled();

        try {
            $this->scheduler->reschedule($booking, $request->startsAt());
        } catch (SlotUnavailable $e) {
            return back()->withInput()->withErrors(['slot' => $e->getMessage()]);
        }

        app(NotificationDispatcher::class)->send(
            $booking->providerProfile->user,
            $hadTime ? 'booking.rescheduled' : 'booking.scheduled',
            $hadTime
                ? $request->user()->name.' moved your '.$booking->serviceRequest->service->name.' booking to '.$booking->scheduled_start->format('l, j F \a\t g:i a').'.'
                : $request->user()->name.' picked '.$booking->scheduled_start->format('l, j F \a\t g:i a').' for your '.$booking->serviceRequest->service->name.' job.',
            route('provider.bookings.show', $booking, false),
        );

        return redirect()->route('bookings.show', $booking)
            ->with('status', ($hadTime ? 'Moved to ' : 'Booked for ').$booking->scheduled_start->format('l, j F \a\t g:i a').'.');
    }

    public function cancel(CancelBookingRequest $request, Booking $booking): RedirectResponse
    {
        try {
            $booking->cancel(UserRole::Customer, $request->validated('cancel_reason'));
        } catch (LogicException $e) {
            // The job started (or was cancelled) while this page was open.
            return back()->with('error', $e->getMessage());
        }

        app(NotificationDispatcher::class)->send(
            $booking->providerProfile->user,
            'booking.cancelled',
            $request->user()->name.' cancelled your '.$booking->serviceRequest->service->name.' booking.',
            route('provider.bookings.show', $booking, false),
        );

        return redirect()->route('bookings.show', $booking)->with('status', $booking->is_late_cancellation
            ? 'Your booking is cancelled. It was within '.Booking::freeCancellationHours().' hours of the start, so it is marked as a late cancellation.'
            : 'Your booking is cancelled, free of charge.');
    }

    /**
     * "Book again": the booking form for the same provider, filled in from this booking.
     */
    public function again(Booking $booking): RedirectResponse
    {
        Gate::authorize('bookAgain', $booking);

        $decision = Gate::inspect('create', [Booking::class, $booking->providerProfile]);
        if ($decision->denied()) {
            return back()->with('error', $decision->message());
        }

        return redirect()->route('bookings.create', [
            'providerProfile' => $booking->providerProfile,
            'service' => $booking->serviceRequest->service_id,
            'again' => $booking->id,
        ]);
    }

    /**
     * The earlier booking to copy, if `again` points at one of this customer's bookings.
     */
    private function draftFrom(Request $request): ?ServiceRequest
    {
        $earlier = $request->filled('again') ? Booking::find($request->integer('again')) : null;

        return $earlier && $request->user()->can('bookAgain', $earlier) ? $earlier->bookAgain() : null;
    }

    /**
     * The day picked in the strip (?date=YYYY-MM-DD), if it is a day that can be booked.
     */
    private function requestedDate(Request $request): ?CarbonImmutable
    {
        $valid = Validator::make($request->only('date'), [
            'date' => StoreBookingRequest::slotRules()['date'],
        ])->passes();

        return $valid ? CarbonImmutable::parse($request->query('date')) : null;
    }

    /**
     * The next days with how many free slots each has, for the "pick a day" strip.
     *
     * @return array<int, array{date: CarbonImmutable, free: int}>
     */
    private function dayStrip(ProviderProfile $provider, ?Booking $except = null): array
    {
        return collect(range(0, config('thikthak.bookings.day_strip_days') - 1))
            ->map(function (int $offset) use ($provider, $except) {
                $day = CarbonImmutable::today()->addDays($offset);

                return ['date' => $day, 'free' => count($provider->availableSlots($day, $except))];
            })
            ->all();
    }
}
