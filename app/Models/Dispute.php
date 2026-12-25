<?php

namespace App\Models;

use App\Enums\DisputeResolutionAction;
use App\Enums\DisputeStatus;
use App\Enums\ModerationActionType;
use App\Enums\PaymentStatus;
use App\Exceptions\DisputeNotAllowed;
use App\Services\NotificationDispatcher;
use App\Support\Money;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

/**
 * F19 Dispute & Complaint Resolution.
 *
 * Lifecycle: Open → Under Review → Resolved / Rejected.
 * Rules:
 *  - Raised by customer or provider against a booking within 7 days.
 *  - One open (Open / Under Review) dispute per booking.
 *  - Booking payout is frozen while a dispute is active.
 *  - Both parties are notified at every step.
 */
class Dispute extends Model
{
    protected $fillable = [
        'booking_id',
        'raised_by',
        'resolved_by',
        'target_user_id',
        'reason',
        'status',
        'opened_at',
        'under_review_at',
        'resolved_at',
        'resolution_action',
        'resolution_reason',
        'refund_amount',
    ];

    protected $attributes = [
        'status' => 'open',
    ];

    protected function casts(): array
    {
        return [
            'status' => DisputeStatus::class,
            'resolution_action' => DisputeResolutionAction::class,
            'opened_at' => 'datetime',
            'under_review_at' => 'datetime',
            'resolved_at' => 'datetime',
            'refund_amount' => 'decimal:2',
        ];
    }

    /** @return BelongsTo<Booking, $this> */
    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class);
    }

    /** @return BelongsTo<User, $this> */
    public function raiser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'raised_by');
    }

    /** @return BelongsTo<User, $this> */
    public function resolver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'resolved_by');
    }

    /** @return BelongsTo<User, $this> */
    public function targetUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'target_user_id');
    }

    /** @return HasMany<DisputeEvidence, $this> */
    public function evidence(): HasMany
    {
        return $this->hasMany(DisputeEvidence::class)->orderBy('uploaded_at')->orderBy('id');
    }

    /** @return HasMany<Refund, $this> */
    public function refunds(): HasMany
    {
        return $this->hasMany(Refund::class);
    }

    public function isActive(): bool
    {
        return $this->status->isActive();
    }

    public function isParticipant(User $user): bool
    {
        $booking = $this->booking;

        return (int) $booking->customer_id === (int) $user->id
            || (int) $booking->providerProfile->user_id === (int) $user->id;
    }

    public function customer(): User
    {
        return $this->booking->customer;
    }

    public function providerUser(): User
    {
        return $this->booking->providerProfile->user;
    }

    public function otherParty(User $user): User
    {
        return (int) $this->customer()->id === (int) $user->id
            ? $this->providerUser()
            : $this->customer();
    }

    /**
     * Class diagram: Dispute::submit().
     * Locks the booking row to enforce "one open dispute per booking" and the 7-day window.
     *
     * @param  array<int, UploadedFile>  $evidenceFiles
     */
    public static function submit(
        Booking $booking,
        User $raiser,
        string $reason,
        array $evidenceFiles = [],
        ?string $evidenceDescription = null,
    ): self {
        $dispute = DB::transaction(function () use ($booking, $raiser, $reason, $evidenceFiles, $evidenceDescription) {
            $locked = Booking::query()
                ->with(['customer', 'providerProfile.user', 'serviceRequest.service'])
                ->whereKey($booking->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            $isCustomer = (int) $locked->customer_id === (int) $raiser->id;
            $isProvider = (int) $locked->providerProfile->user_id === (int) $raiser->id;

            if (! $isCustomer && ! $isProvider) {
                throw DisputeNotAllowed::notParticipant();
            }

            if (! $locked->isWithinDisputeWindow()) {
                throw DisputeNotAllowed::outsideWindow((int) config('thikthak.disputes.window_days', 7));
            }

            if ($locked->hasOpenDispute()) {
                throw DisputeNotAllowed::alreadyOpen();
            }

            $dispute = self::create([
                'booking_id' => $locked->getKey(),
                'raised_by' => $raiser->getKey(),
                'reason' => trim($reason),
                'status' => DisputeStatus::Open,
                'opened_at' => now(),
            ]);

            foreach ($evidenceFiles as $file) {
                $dispute->storeEvidenceFile($raiser, $file, $evidenceDescription);
            }

            return $dispute->load(['booking.customer', 'booking.providerProfile.user', 'booking.serviceRequest.service', 'evidence']);
        });

        $serviceName = $dispute->booking->serviceRequest->service->name;
        $dispute->notifyBothParties(
            'dispute.opened',
            "Dispute #{$dispute->id} was opened for booking #{$dispute->booking_id} ({$serviceName}) by {$raiser->name}. Payout is frozen until resolved.",
        );

        return $dispute;
    }

    /**
     * Class diagram: Dispute::addEvidence(filePath).
     * Supports either an UploadedFile (stored on private local disk) or an existing storage path string.
     */
    public function addEvidence(User $uploader, UploadedFile|string $file, ?string $description = null): DisputeEvidence
    {
        if (! $this->isActive()) {
            throw DisputeNotAllowed::alreadyClosed();
        }

        if (! $this->isParticipant($uploader) && ! $uploader->isAdmin()) {
            throw DisputeNotAllowed::notParticipant();
        }

        $max = (int) config('thikthak.disputes.max_evidence_files', 10);
        if ($this->evidence()->count() >= $max) {
            throw DisputeNotAllowed::evidenceLimitReached($max);
        }

        $evidence = $file instanceof UploadedFile
            ? $this->storeEvidenceFile($uploader, $file, $description)
            : $this->evidence()->create([
                'uploaded_by' => $uploader->getKey(),
                'file_path' => $file,
                'original_name' => basename($file),
                'description' => filled($description) ? trim($description) : null,
                'uploaded_at' => now(),
            ]);

        if ($this->isParticipant($uploader)) {
            $other = $this->otherParty($uploader);
            app(NotificationDispatcher::class)->send(
                $other,
                'dispute.evidence_added',
                "{$uploader->name} uploaded new evidence on dispute #{$this->id} (booking #{$this->booking_id}).",
            );
        }

        return $evidence;
    }

    /**
     * Admin starts reviewing an open dispute: Open → Under Review.
     */
    public function markUnderReview(User $admin): self
    {
        if (! $this->status->canMoveTo(DisputeStatus::UnderReview)) {
            throw DisputeNotAllowed::invalidTransition();
        }

        $this->status = DisputeStatus::UnderReview;
        $this->under_review_at = now();
        $this->save();

        $this->notifyBothParties(
            'dispute.under_review',
            "Dispute #{$this->id} (booking #{$this->booking_id}) is now under review by {$admin->name}.",
        );

        return $this;
    }

    /**
     * Class diagram: Dispute::resolve(action).
     * Moves an active dispute to Resolved (with refund, warning, or suspension) or Rejected.
     */
    public function resolve(
        User $admin,
        DisputeResolutionAction $action,
        string $reason,
        ?float $refundAmount = null,
        ?User $targetUser = null,
        ?int $suspensionDays = null,
    ): self {
        $resolved = DB::transaction(function () use ($admin, $action, $reason, $refundAmount, $targetUser, $suspensionDays) {
            $locked = self::query()
                ->with(['booking.customer', 'booking.providerProfile.user', 'booking.payments', 'raiser'])
                ->whereKey($this->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if (! $locked->isActive()) {
                throw DisputeNotAllowed::alreadyClosed();
            }

            $cleanReason = trim($reason);
            $nextStatus = $action === DisputeResolutionAction::Rejected
                ? DisputeStatus::Rejected
                : DisputeStatus::Resolved;

            $finalRefundAmount = null;
            $resolvedTargetId = null;

            if ($action === DisputeResolutionAction::FullRefund) {
                $payment = $locked->refundablePayment();
                $refund = $payment->refund($admin, "Dispute #{$locked->id}: {$cleanReason}", null, $locked);
                $finalRefundAmount = (float) $refund->amount;
            } elseif ($action === DisputeResolutionAction::PartialRefund) {
                $payment = $locked->refundablePayment();
                if ($refundAmount === null || $refundAmount <= 0 || $refundAmount >= (float) $payment->amount) {
                    throw DisputeNotAllowed::invalidRefundAmount((float) $payment->amount);
                }
                $refund = $payment->refund($admin, "Dispute #{$locked->id}: {$cleanReason}", $refundAmount, $locked);
                $finalRefundAmount = (float) $refund->amount;
            } elseif ($action === DisputeResolutionAction::Warning) {
                $target = $targetUser ?? $locked->otherParty($locked->raiser);
                $resolvedTargetId = $target->getKey();
            } elseif ($action === DisputeResolutionAction::Suspension) {
                $target = $targetUser ?? $locked->otherParty($locked->raiser);
                $days = max(1, (int) ($suspensionDays ?? config('thikthak.disputes.default_suspension_days', 7)));
                $admin->moderateUser($target, ModerationActionType::Suspend, "Dispute #{$locked->id}: {$cleanReason}", $days);
                $resolvedTargetId = $target->getKey();
            }

            $locked->forceFill([
                'status' => $nextStatus,
                'resolution_action' => $action,
                'resolution_reason' => $cleanReason,
                'refund_amount' => $finalRefundAmount,
                'target_user_id' => $resolvedTargetId,
                'resolved_by' => $admin->getKey(),
                'resolved_at' => now(),
            ])->save();

            return $locked->fresh(['booking.customer', 'booking.providerProfile.user', 'resolver', 'targetUser', 'refunds']);
        });

        $this->setRawAttributes($resolved->getAttributes(), true);

        $eventType = $resolved->status === DisputeStatus::Rejected ? 'dispute.rejected' : 'dispute.resolved';
        $detail = $resolved->resolutionSummary();

        $resolved->notifyBothParties(
            $eventType,
            "Dispute #{$resolved->id} (booking #{$resolved->booking_id}) was {$resolved->status->label()}: {$detail}. Note: {$resolved->resolution_reason}",
        );

        return $resolved;
    }

    public function resolutionSummary(): string
    {
        if (! $this->resolution_action) {
            return 'Pending review';
        }

        return match ($this->resolution_action) {
            DisputeResolutionAction::FullRefund => 'Full refund of '.Money::bdt($this->refund_amount),
            DisputeResolutionAction::PartialRefund => 'Partial refund of '.Money::bdt($this->refund_amount),
            DisputeResolutionAction::Warning => 'Formal warning issued to '.($this->targetUser?->name ?? 'party'),
            DisputeResolutionAction::Suspension => 'Account suspended for '.($this->targetUser?->name ?? 'party'),
            DisputeResolutionAction::Rejected => 'Dispute rejected (no action taken)',
        };
    }

    #[Scope]
    protected function open(Builder $query): void
    {
        $query->whereIn('status', DisputeStatus::activeValues());
    }

    #[Scope]
    protected function withStatus(Builder $query, ?DisputeStatus $status): void
    {
        $query->when($status, fn (Builder $q) => $q->where('status', $status->value));
    }

    #[Scope]
    protected function involving(Builder $query, User $user): void
    {
        $query->where(function (Builder $q) use ($user) {
            $q->where('raised_by', $user->id)
                ->orWhereHas('booking', fn (Builder $b) => $b
                    ->where('customer_id', $user->id)
                    ->orWhereHas('providerProfile', fn (Builder $p) => $p->where('user_id', $user->id)));
        });
    }

    private function refundablePayment(): Payment
    {
        $payment = $this->booking->payments()
            ->where('status', PaymentStatus::Paid->value)
            ->latest('settled_at')
            ->first();

        if ($payment === null) {
            throw DisputeNotAllowed::noRefundablePayment();
        }

        return $payment;
    }

    private function storeEvidenceFile(User $uploader, UploadedFile $file, ?string $description): DisputeEvidence
    {
        $path = $file->store("disputes/{$this->id}", 'local');

        return $this->evidence()->create([
            'uploaded_by' => $uploader->getKey(),
            'file_path' => $path,
            'original_name' => $file->getClientOriginalName(),
            'description' => filled($description) ? trim($description) : null,
            'uploaded_at' => now(),
        ]);
    }

    private function notifyBothParties(string $eventType, string $body): void
    {
        $dispatcher = app(NotificationDispatcher::class);
        $recipients = collect([$this->customer(), $this->providerUser()])->unique('id');

        foreach ($recipients as $recipient) {
            $dispatcher->send($recipient, $eventType, $body);
        }
    }
}
