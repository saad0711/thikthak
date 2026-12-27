<?php

namespace App\Models;

use App\Enums\BookingStatus;
use App\Enums\PaymentStatus;
use App\Enums\ServiceRequestStatus;
use App\Enums\UserRole;
use App\Support\Money;
use Carbon\CarbonInterface;
use Database\Factories\BookingFactory;
use App\Models\Concerns\HasDisputes;
use App\Models\Concerns\HasJobTracking;
use App\Models\Concerns\HasPromoCode;
use App\Models\Concerns\HasReview;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * An appointment between a customer and a provider.
 *
 * Created two ways: F5 when a customer accepts a quotation (no time yet; the
 * customer picks one with F7), and F7 when a customer books a free slot directly.
 *
 * The F7 time rules (24-hour free cancellation, when rescheduling closes) live
 * here. Checking that a slot is actually free needs a database lock, so that
 * part is in App\Services\BookingScheduler.
 *
 * Other features add their behaviour through traits: F15 HasJobTracking
 * (status steps, start code, timeline), F9 HasPromoCode and F10 HasReview.
 */
class Booking extends Model
{
    /** @use HasFactory<BookingFactory> */
    use HasDisputes, HasFactory, HasJobTracking, HasPromoCode, HasReview;

    protected $fillable = [
        'service_request_id',
        'quotation_id',
        'customer_id',
        'provider_profile_id',
        'scheduled_start',
        'scheduled_end',
        'agreed_price',
        'discount',
        'status',
        'cancelled_at',
        'cancelled_by',
        'is_late_cancellation',
    ];

    /**
     * Only the customer may see the start code, so it never goes out in JSON.
     *
     * @var list<string>
     */
    protected $hidden = ['start_code'];

    /**
     * New bookings start as Confirmed.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'status' => 'confirmed',
        'discount' => 0,
        'is_late_cancellation' => false,
    ];

    protected function casts(): array
    {
        return [
            'scheduled_start' => 'datetime',
            'scheduled_end' => 'datetime',
            'agreed_price' => 'decimal:2',
            'discount' => 'decimal:2',
            'status' => BookingStatus::class,
            'cancelled_at' => 'datetime',
            'cancelled_by' => UserRole::class,
            'is_late_cancellation' => 'boolean',
            'start_code' => 'encrypted',
            'completed_at' => 'datetime',
            'customer_confirmed_at' => 'datetime',
        ];
    }

    /**
     * The customer's job this booking is for. The service and area come from it.
     *
     * @return BelongsTo<ServiceRequest, $this>
     */
    public function serviceRequest(): BelongsTo
    {
        return $this->belongsTo(ServiceRequest::class);
    }

    /** @return BelongsTo<Quotation, $this> */
    public function quotation(): BelongsTo
    {
        return $this->belongsTo(Quotation::class);
    }

    /** @return BelongsTo<User, $this> */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'customer_id');
    }

    /** @return BelongsTo<ProviderProfile, $this> */
    public function providerProfile(): BelongsTo
    {
        return $this->belongsTo(ProviderProfile::class);
    }

    /**
     * The instant-job offer this booking came from (F6), if any.
     *
     * @return BelongsTo<DispatchOffer, $this>
     */
    public function dispatchOffer(): BelongsTo
    {
        return $this->belongsTo(DispatchOffer::class);
    }

    /**
     * Every attempt to pay for this booking (F8). At most one ends Paid.
     *
     * @return HasMany<Payment, $this>
     */
    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    /**
     * The payment that settled this booking (Paid, or Refunded later), if any.
     */
    public function settledPayment(): ?Payment
    {
        return $this->payments()
            ->whereIn('status', [PaymentStatus::Paid->value, PaymentStatus::Refunded->value])
            ->latest('settled_at')
            ->first();
    }

    /**
     * The payment that counts right now: the settled one, or else one still
     * waiting. Failed and abandoned attempts are skipped.
     */
    public function currentPayment(): ?Payment
    {
        return $this->payments
            ->sortByDesc('id')
            ->first(fn (Payment $payment) => ! in_array($payment->status, [PaymentStatus::Failed, PaymentStatus::Cancelled], true));
    }

    public function pendingPayment(): ?Payment
    {
        return $this->payments()->where('status', PaymentStatus::Pending->value)->latest('id')->first();
    }

    /**
     * Business rule (F8): the customer pays after the job, once.
     */
    public function canBePaid(): bool
    {
        return $this->status === BookingStatus::Completed && $this->settledPayment() === null;
    }

    /**
     * Business rule (F15): the provider can mark the job done only once it is
     * In progress, which needs the customer's start code.
     */
    public function canBeCompleted(): bool
    {
        return $this->status === BookingStatus::InProgress;
    }

    /**
     * The job is done: the booking becomes Completed, the customer's request
     * is closed as Completed, and the customer can pay (F8).
     */
    public function complete(?string $note = null): void
    {
        if (! $this->canBeCompleted()) {
            throw new LogicException('Only a job in progress can be marked done.');
        }

        $this->status = BookingStatus::Completed;
        $this->completed_at = now();
        $this->save();
        $this->recordStatus(BookingStatus::Completed, $note);

        $request = $this->serviceRequest;
        if ($request->status->canMoveTo(ServiceRequestStatus::Completed)) {
            $request->transitionTo(ServiceRequestStatus::Completed);
        }
    }

    /**
     * Derived attribute `/ payable` from the class diagram.
     */
    public function payable(): float
    {
        return max(0.0, round((float) $this->agreed_price - (float) $this->discount, 2));
    }

    public function payableLabel(): string
    {
        return Money::bdt($this->payable());
    }

    public static function freeCancellationHours(): int
    {
        return (int) config('thikthak.bookings.free_cancellation_hours');
    }

    /**
     * A booking from an accepted quote (F5) has no time until the customer picks one.
     */
    public function isScheduled(): bool
    {
        return $this->scheduled_start !== null;
    }

    /**
     * Still going to happen: active, and the start time (if chosen) is in the future.
     */
    public function isUpcoming(): bool
    {
        return $this->status->isActive() && (! $this->isScheduled() || $this->scheduled_start->isFuture());
    }

    /**
     * Business rule: cancelling is free until 24 hours before the start.
     */
    public function isInFreeCancellationWindow(): bool
    {
        return ! $this->isScheduled()
            || now()->lte($this->scheduled_start->copy()->subHours(self::freeCancellationHours()));
    }

    /**
     * Either side can cancel any upcoming booking. Late ones are flagged, not blocked.
     * A job already in progress can't be cancelled, even if it started before its booked time.
     */
    public function canBeCancelled(): bool
    {
        return $this->isUpcoming() && $this->hasNotStarted();
    }

    public static function noShowMinutes(): int
    {
        return (int) config('thikthak.bookings.no_show_minutes');
    }

    /**
     * The booked time has passed and the job still hasn't started. Only the
     * customer's start code starts a job (F15), so "On the way" or "Arrived"
     * alone doesn't count.
     */
    public function isNoShow(): bool
    {
        return $this->hasNotStarted()
            && $this->isScheduled()
            && now()->gte($this->scheduled_start->copy()->addMinutes(self::noShowMinutes()));
    }

    /**
     * Who can cancel: either side while the booking is upcoming, the customer
     * also after a no-show, and an admin (F20) any job that hasn't started.
     */
    public function canBeCancelledBy(UserRole $by): bool
    {
        return match ($by) {
            UserRole::Customer => $this->canBeCancelled() || $this->isNoShow(),
            UserRole::Provider => $this->canBeCancelled(),
            UserRole::Admin => $this->hasNotStarted(),
        };
    }

    private function hasNotStarted(): bool
    {
        return $this->status->isActive() && $this->status !== BookingStatus::InProgress;
    }

    /**
     * Who cancelled, in words.
     */
    public function cancelledByLabel(): string
    {
        return match ($this->cancelled_by) {
            UserRole::Provider => 'provider',
            UserRole::Admin => 'ThikThak team',
            default => 'customer',
        };
    }

    /**
     * Business rule: a booking can be moved until the free-cancellation window closes.
     * A booking with no time yet can always have one picked.
     */
    public function canBeRescheduled(): bool
    {
        // F15: once the provider has set off, the job can't be moved.
        return $this->isUpcoming() && ! $this->isUnderway() && $this->isInFreeCancellationWindow();
    }

    /**
     * Cancel the booking. The slot becomes free again (only active bookings hold
     * slots), and the customer's request is closed as Cancelled.
     *
     * The row is locked and read again first, so cancelling can't cross with
     * the provider moving the job on (F15 advanceTo() does the same).
     */
    public function cancel(UserRole $by, ?string $reason = null): void
    {
        DB::transaction(function () use ($by, $reason) {
            $this->lockAndReload();

            if (! $this->canBeCancelledBy($by)) {
                throw new LogicException('This booking can no longer be cancelled.');
            }

            // Never "late" when the provider didn't show up or an admin cancelled it.
            $this->is_late_cancellation = $by !== UserRole::Admin
                && ! $this->isNoShow()
                && ! $this->isInFreeCancellationWindow();
            $this->status = BookingStatus::Cancelled;
            $this->cancelled_at = now();
            $this->cancelled_by = $by;
            $this->cancel_reason = filled($reason) ? $reason : null;
            $this->save();

            $request = $this->serviceRequest;
            if ($request->status->canMoveTo(ServiceRequestStatus::Cancelled)) {
                $request->cancelled_at = now();
                $request->cancel_reason = 'Booking cancelled by the '.$this->cancelledByLabel().'.';
                $request->transitionTo(ServiceRequestStatus::Cancelled);
            }
        });
    }

    /**
     * Lock this booking's row until the transaction ends, and take its latest
     * values, in case someone else changed it since it was loaded.
     */
    private function lockAndReload(): void
    {
        $latest = self::query()->whereKey($this->getKey())->lockForUpdate()->firstOrFail();

        $this->setRawAttributes($latest->getAttributes(), true);
    }

    /**
     * Move the booking to a new start time, keeping its length, or set the first
     * time for a booking from an accepted quote. BookingScheduler checks the new
     * slot is free before calling this.
     */
    public function reschedule(CarbonInterface $start): void
    {
        $minutes = $this->durationMinutes();

        if ($this->isScheduled()) {
            $this->status = BookingStatus::Rescheduled;
        }

        $this->scheduled_start = $start;
        $this->scheduled_end = $start->copy()->addMinutes($minutes);
        $this->save();

        $this->serviceRequest->update(['deadline' => $start->toDateString()]);
    }

    /**
     * "Book again": a new, unsaved request with the same service, job details and
     * area, for the booking form to start from.
     */
    public function bookAgain(): ServiceRequest
    {
        $old = $this->serviceRequest;

        return new ServiceRequest([
            'service_id' => $old->service_id,
            'title' => $old->title,
            'description' => $old->description,
            'area_name' => $old->area_name,
        ]);
    }

    /**
     * The booked length, or the provider's slot length if no time is set yet.
     */
    public function durationMinutes(): int
    {
        return $this->isScheduled()
            ? (int) $this->scheduled_start->diffInMinutes($this->scheduled_end)
            : (int) $this->providerProfile->slot_minutes;
    }

    public function priceLabel(): string
    {
        return Money::bdt($this->agreed_price);
    }

    public function timeLabel(): string
    {
        if (! $this->isScheduled()) {
            return 'Time not chosen yet';
        }

        return $this->scheduled_start->format('D, j M Y · g:i a').' – '.$this->scheduled_end->format('g:i a');
    }

    #[Scope]
    protected function active(Builder $query): void
    {
        $query->whereIn('status', BookingStatus::activeValues());
    }

    /**
     * Active bookings that haven't started yet, including ones still waiting for a time.
     */
    #[Scope]
    protected function upcoming(Builder $query): void
    {
        $query->active()->where(fn (Builder $q) => $q
            ->whereNull('scheduled_start')
            ->orWhere('scheduled_start', '>', now()));
    }

    /**
     * Everything that isn't upcoming: finished, cancelled, or its time has passed.
     */
    #[Scope]
    protected function past(Builder $query): void
    {
        $query->where(fn (Builder $q) => $q
            ->whereNotIn('status', BookingStatus::activeValues())
            ->orWhere('scheduled_start', '<=', now()));
    }

    /**
     * Bookings that overlap the time range start–end.
     */
    #[Scope]
    protected function overlapping(Builder $query, CarbonInterface $start, CarbonInterface $end): void
    {
        $query->where('scheduled_start', '<', $end)->where('scheduled_end', '>', $start);
    }

    #[Scope]
    protected function forCustomer(Builder $query, User $customer): void
    {
        $query->where('customer_id', $customer->id);
    }
}
