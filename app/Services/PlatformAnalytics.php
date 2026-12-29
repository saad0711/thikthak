<?php

namespace App\Services;

use App\Enums\BookingStatus;
use App\Enums\PaymentStatus;
use App\Models\Booking;
use App\Models\Payment;
use Carbon\CarbonImmutable;
use Carbon\CarbonPeriod;
use Illuminate\Support\Collection;

/**
 * F20 Admin Analytics: the platform's KPIs for a date range.
 *
 * - Bookings: bookings created in the range, and the share that was cancelled.
 * - Transaction volume and commission revenue: payments settled (Paid) in the range,
 *   less any part refunded.
 * - Active providers: providers who got at least one booking in the range.
 * - Top categories: the categories with the most (not cancelled) bookings.
 *
 * Grouping by day happens in PHP, so the same code works on MariaDB and SQLite.
 */
class PlatformAnalytics
{
    /**
     * @return array{
     *     bookings: int, cancelled: int, cancellation_rate: float, volume: float,
     *     commission: float, payments: int, active_providers: int,
     *     top_categories: Collection<int, array{name: string, bookings: int}>,
     *     daily: Collection<int, array{date: CarbonImmutable, bookings: int, volume: float}>
     * }
     */
    public function report(CarbonImmutable $from, CarbonImmutable $to): array
    {
        $start = $from->startOfDay();
        $end = $to->endOfDay();

        $bookings = Booking::query()
            ->whereBetween('created_at', [$start, $end])
            ->with('serviceRequest.service.category')
            ->get();

        $payments = Payment::query()
            ->where('status', PaymentStatus::Paid->value)
            ->whereBetween('settled_at', [$start, $end])
            ->with('refunds')
            ->get();

        $cancelled = $bookings->where('status', BookingStatus::Cancelled)->count();
        $kept = $bookings->reject(fn (Booking $booking) => $booking->status === BookingStatus::Cancelled);

        return [
            'bookings' => $bookings->count(),
            'cancelled' => $cancelled,
            'cancellation_rate' => $bookings->isEmpty() ? 0.0 : round(100 * $cancelled / $bookings->count(), 1),
            'volume' => round((float) $payments->sum(fn (Payment $payment) => $payment->refundableAmount()), 2),
            'commission' => round((float) $payments->sum(fn (Payment $payment) => $payment->netCommission()), 2),
            'payments' => $payments->count(),
            'active_providers' => $bookings->pluck('provider_profile_id')->unique()->count(),
            'top_categories' => $kept
                ->groupBy(fn (Booking $booking) => $booking->serviceRequest->service->category->name)
                ->map(fn (Collection $group, string $name) => ['name' => $name, 'bookings' => $group->count()])
                ->sortByDesc('bookings')
                ->take(5)
                ->values(),
            'daily' => $this->daily($start, $end, $bookings, $payments),
        ];
    }

    /**
     * One entry per day in the range, including days with nothing.
     *
     * @param  Collection<int, Booking>  $bookings
     * @param  Collection<int, Payment>  $payments
     * @return Collection<int, array{date: CarbonImmutable, bookings: int, volume: float}>
     */
    private function daily(CarbonImmutable $start, CarbonImmutable $end, Collection $bookings, Collection $payments): Collection
    {
        $bookingsByDay = $bookings->countBy(fn (Booking $booking) => $booking->created_at->toDateString());
        $volumeByDay = $payments->groupBy(fn (Payment $payment) => $payment->settled_at->toDateString())
            ->map(fn (Collection $group) => round((float) $group->sum(fn (Payment $payment) => $payment->refundableAmount()), 2));

        return collect(CarbonPeriod::create($start, '1 day', $end->startOfDay()))
            ->map(fn ($day) => CarbonImmutable::instance($day))
            ->map(fn (CarbonImmutable $day) => [
                'date' => $day,
                'bookings' => (int) ($bookingsByDay[$day->toDateString()] ?? 0),
                'volume' => (float) ($volumeByDay[$day->toDateString()] ?? 0),
            ])
            ->values();
    }
}
