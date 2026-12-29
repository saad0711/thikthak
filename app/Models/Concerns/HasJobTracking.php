<?php

namespace App\Models\Concerns;

use App\Enums\BookingStatus;
use App\Models\JobStatusUpdate;
use App\Services\NotificationDispatcher;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * F15 Job Status Tracking, added to the shared Booking model.
 *
 * Confirmed (or Rescheduled) → On the way → Arrived → In progress → Completed.
 * Only the next step forward is allowed. Moving to In progress needs the
 * customer's 4-digit start code, which proves the provider is on site. The
 * customer then confirms the job is done, or it confirms itself after 24 hours.
 */
trait HasJobTracking
{
    public const AUTO_CONFIRM_HOURS = 24;

    /** Start code tries per booking before the provider has to wait. */
    public const START_CODE_TRIES = 5;

    public const START_CODE_WAIT_MINUTES = 15;

    /**
     * Every new booking gets a start code (F5 quotes, F6 instant jobs and F7 slots).
     */
    protected static function bootHasJobTracking(): void
    {
        static::creating(function (self $booking) {
            $booking->start_code ??= self::newStartCode();
        });

        // However a booking becomes Completed (complete(), a seeder, an admin fix),
        // record when, so the 24-hour auto-confirm can work.
        static::saving(function (self $booking) {
            if ($booking->status === BookingStatus::Completed && $booking->completed_at === null) {
                $booking->completed_at = now();
            }
        });
    }

    public static function newStartCode(): string
    {
        return str_pad((string) random_int(0, 9999), 4, '0', STR_PAD_LEFT);
    }

    /**
     * Each step the job has been through, oldest first.
     *
     * @return HasMany<JobStatusUpdate, $this>
     */
    public function statusUpdates(): HasMany
    {
        return $this->hasMany(JobStatusUpdate::class)->orderBy('occurred_at')->orderBy('id');
    }

    /**
     * The timeline the customer sees: when it was booked, then every step.
     *
     * @return Collection<int, array{label: string, at: CarbonInterface, note: ?string}>
     */
    public function timeline(): Collection
    {
        return collect([['label' => 'Booked', 'at' => $this->created_at, 'note' => null]])
            ->concat($this->statusUpdates->map(fn (JobStatusUpdate $update) => [
                'label' => $update->status->label(),
                'at' => $update->occurred_at,
                'note' => $update->note,
            ]))
            ->when($this->customer_confirmed_at, fn (Collection $items) => $items->push([
                'label' => 'Confirmed by the customer',
                'at' => $this->customer_confirmed_at,
                'note' => null,
            ]));
    }

    /**
     * The only status the provider can move the job to next, if any.
     */
    public function nextJobStatus(): ?BookingStatus
    {
        return match ($this->status) {
            BookingStatus::Confirmed, BookingStatus::Rescheduled => $this->isScheduled() && $this->isJobDay() ? BookingStatus::OnTheWay : null,
            BookingStatus::OnTheWay => BookingStatus::Arrived,
            BookingStatus::Arrived => BookingStatus::InProgress,
            BookingStatus::InProgress => BookingStatus::Completed,
            default => null,
        };
    }

    /**
     * The provider can only set off on the day of the job (or after its time, if late).
     */
    public function isJobDay(): bool
    {
        return $this->isScheduled() && now()->gte($this->scheduled_start->copy()->startOfDay());
    }

    /**
     * Has the job started? From then on it can't be moved to another time.
     */
    public function isUnderway(): bool
    {
        return in_array($this->status, [BookingStatus::OnTheWay, BookingStatus::Arrived, BookingStatus::InProgress], true);
    }

    public function startCodeMatches(?string $code): bool
    {
        return $this->start_code !== null && $code !== null && hash_equals($this->start_code, trim($code));
    }

    /**
     * Move the job one step forward and add it to the timeline.
     * Completed goes through complete(), so the request and payment rules run too.
     *
     * The row is locked and read again first, so a job the customer has just
     * cancelled can't become active again.
     */
    public function advanceTo(BookingStatus $status, ?string $note = null): void
    {
        DB::transaction(function () use ($status, $note) {
            $this->lockAndReload();

            if ($status !== $this->nextJobStatus()) {
                throw new LogicException($this->status === BookingStatus::Cancelled
                    ? 'This booking has been cancelled.'
                    : 'The job can only move to the next step.');
            }

            if ($status === BookingStatus::Completed) {
                $this->complete($note);

                return;
            }

            $this->status = $status;
            $this->save();
            $this->recordStatus($status, $note);
        });
    }

    public function recordStatus(BookingStatus $status, ?string $note = null): void
    {
        $this->statusUpdates()->create([
            'status' => $status,
            'note' => filled($note) ? $note : null,
            'occurred_at' => now(),
        ]);

        DB::afterCommit(fn () => $this->announceStatus($status));
    }

    /**
     * F11: tell the customer about each step.
     */
    private function announceStatus(BookingStatus $status): void
    {
        $provider = $this->providerProfile->user->name;
        $service = $this->serviceRequest->service->name;

        $body = match ($status) {
            BookingStatus::OnTheWay => "{$provider} is on the way for your {$service} job.",
            BookingStatus::Arrived => "{$provider} has arrived. Give them your 4-digit start code to begin.",
            BookingStatus::InProgress => "{$provider} has started your {$service} job.",
            BookingStatus::Completed => $this->payable() > 0
                ? "{$provider} marked your {$service} job as done. Please confirm it and pay {$this->payableLabel()}."
                : "{$provider} marked your {$service} job as done. Please confirm it.",
            default => null,
        };

        if ($body !== null) {
            app(NotificationDispatcher::class)->send($this->customer, 'job.'.$status->value, $body, route('bookings.show', $this, false));
        }
    }

    /**
     * The customer can confirm a completed job once.
     */
    public function awaitsCustomerConfirmation(): bool
    {
        return $this->status === BookingStatus::Completed && $this->customer_confirmed_at === null;
    }

    public function confirmCompletion(): void
    {
        if (! $this->awaitsCustomerConfirmation()) {
            throw new LogicException('Only a completed job can be confirmed, and only once.');
        }

        $this->customer_confirmed_at = now();
        $this->save();
    }

    /**
     * When the job confirms itself if the customer doesn't.
     */
    public function autoConfirmsAt(): ?CarbonInterface
    {
        return $this->completed_at?->copy()->addHours(self::AUTO_CONFIRM_HOURS);
    }
}
