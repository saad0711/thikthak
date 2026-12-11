<?php

namespace App\Models\Concerns;

use App\Enums\BookingStatus;
use App\Enums\UserRole;
use App\Models\Booking;
use App\Models\Service;
use App\Services\SlotGenerator;
use Carbon\CarbonImmutable;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Collection;

/**
 * F7 Appointment Scheduling, added to the shared ProviderProfile model.
 *
 * F14's SlotGenerator makes the slots from working hours and days off; this
 * trait removes the ones that are already booked. The bookings() relation
 * itself comes from F5's HasQuotations trait.
 */
trait HasBookings
{
    /**
     * Active bookings that touch the given day, earliest first.
     *
     * @return Collection<int, Booking>
     */
    public function bookingsOn(DateTimeInterface|string $date, ?Booking $except = null): Collection
    {
        $day = CarbonImmutable::parse($date)->startOfDay();

        return $this->bookings()
            ->active()
            ->overlapping($day, $day->addDay())
            ->when($except, fn ($query) => $query->whereKeyNot($except->getKey()))
            ->orderBy('scheduled_start')
            ->get();
    }

    /**
     * Booked time ranges in the shape SlotGenerator expects: [['start' => 'H:i', 'end' => 'H:i'], ...].
     *
     * @return array<int, array{start: string, end: string}>
     */
    public function busyTimesOn(DateTimeInterface|string $date, ?Booking $except = null): array
    {
        return $this->bookingsOn($date, $except)
            ->map(fn (Booking $booking) => [
                'start' => $booking->scheduled_start->format('H:i'),
                'end' => $booking->scheduled_end->format('H:i'),
            ])
            ->all();
    }

    /**
     * Free slot start times on a day ("H:i"). This is the provider's availableSlots()
     * in the class diagram. Pass $except when moving a booking, so its own slot
     * counts as free.
     *
     * @return array<int, string>
     */
    public function availableSlots(DateTimeInterface|string $date, ?Booking $except = null): array
    {
        return app(SlotGenerator::class)->generate($this, $date, $this->busyTimesOn($date, $except));
    }

    /**
     * The provider's own price for one of their services, or null if they don't offer it.
     */
    public function priceFor(Service|int $service): ?string
    {
        $id = $service instanceof Service ? $service->getKey() : $service;

        $offered = $this->relationLoaded('services')
            ? $this->services->firstWhere('id', $id)
            : $this->services()->whereKey($id)->first();

        return $offered?->pivot->price;
    }

    /**
     * Business rule: provider cancellations lower reliability (F18 uses this score).
     *
     * Reliability = the share of the provider's bookings they did NOT cancel, 0–100.
     * Cancellations by the customer don't count against the provider. A provider
     * with no bookings yet starts at 100.
     */
    public function reliabilityScore(): float
    {
        $total = $this->bookings()->count();

        if ($total === 0) {
            return 100.0;
        }

        $cancelledByProvider = $this->bookings()
            ->where('status', BookingStatus::Cancelled->value)
            ->where('cancelled_by', UserRole::Provider->value)
            ->count();

        return round(100 * ($total - $cancelledByProvider) / $total, 1);
    }

    /**
     * Customers can book this provider: findable (F2), has working hours (F14)
     * and offers at least one service customers can see (F13).
     */
    public function acceptsBookings(): bool
    {
        return $this->isDiscoverable()
            && $this->hasWorkingHours()
            && $this->services()->available()->exists();
    }
}
