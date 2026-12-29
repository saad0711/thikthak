<?php

namespace App\Services;

use App\Enums\ServiceRequestMode;
use App\Enums\ServiceRequestStatus;
use App\Exceptions\SlotUnavailable;
use App\Models\Booking;
use App\Models\ProviderProfile;
use App\Models\Service;
use App\Models\ServiceRequest;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;
use LogicException;

/**
 * F7: books and moves appointments without double booking.
 *
 * Both actions run in a database transaction that first locks the provider's
 * row. A second customer trying to book the same provider at the same moment
 * waits for the first to finish, then sees the slot as taken.
 *
 * A booking from an accepted quote (F5) gets its time through reschedule().
 */
class BookingScheduler
{
    /**
     * Book a free slot. Creates the customer's job (a "direct" service request,
     * already Assigned to this provider) and its booking.
     *
     * @param  array{description: string, area_name: string}  $job
     */
    public function book(User $customer, ProviderProfile $provider, Service $service, CarbonImmutable $start, array $job): Booking
    {
        return DB::transaction(function () use ($customer, $provider, $service, $start, $job) {
            $this->lockProvider($provider);
            $this->ensureSlotIsFree($provider, $start);

            $price = $provider->priceFor($service)
                ?? throw new InvalidArgumentException('This provider does not offer '.$service->name.'.');

            $serviceRequest = new ServiceRequest([
                'service_id' => $service->id,
                'title' => Str::limit($service->name.' with '.$provider->user->name, 120, ''),
                'description' => $job['description'],
                'budget_min' => $price,
                'budget_max' => $price,
                'deadline' => $start->toDateString(),
                'area_name' => $job['area_name'],
            ]);
            $serviceRequest->customer()->associate($customer);
            $serviceRequest->request_mode = ServiceRequestMode::Direct;
            $serviceRequest->status = ServiceRequestStatus::Assigned;
            $serviceRequest->save();

            $booking = new Booking([
                'scheduled_start' => $start,
                'scheduled_end' => $start->addMinutes($provider->slot_minutes),
                'agreed_price' => $price,
            ]);
            $booking->serviceRequest()->associate($serviceRequest);
            $booking->customer()->associate($customer);
            $booking->providerProfile()->associate($provider);
            $booking->save();

            return $booking;
        });
    }

    /**
     * Move a booking to another free slot of the same provider, or pick the
     * first time for a booking from an accepted quote (F5).
     */
    public function reschedule(Booking $booking, CarbonImmutable $start): void
    {
        DB::transaction(function () use ($booking, $start) {
            $this->lockProvider($booking->providerProfile);

            if (! $booking->refresh()->canBeRescheduled()) {
                throw new LogicException('This booking can no longer be rescheduled.');
            }

            // The booking's own slot counts as free, so it can move by part of a slot.
            $this->ensureSlotIsFree($booking->providerProfile, $start, $booking);

            $booking->reschedule($start);
        });
    }

    /**
     * Hold a lock on the provider's row until the transaction ends.
     */
    private function lockProvider(ProviderProfile $provider): void
    {
        ProviderProfile::query()->whereKey($provider->getKey())->lockForUpdate()->first();
    }

    /**
     * Business rule: no double booking. The start must be one of the provider's
     * free slots right now (working hours, not a day off, not past, not booked).
     */
    private function ensureSlotIsFree(ProviderProfile $provider, CarbonImmutable $start, ?Booking $except = null): void
    {
        if ($start->isPast() || ! in_array($start->format('H:i'), $provider->availableSlots($start, $except), true)) {
            throw SlotUnavailable::at($start);
        }
    }
}
