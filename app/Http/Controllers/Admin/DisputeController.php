<?php

namespace App\Http\Controllers\Admin;

use App\Enums\DisputeResolutionAction;
use App\Enums\DisputeStatus;
use App\Exceptions\DisputeNotAllowed;
use App\Exceptions\ModerationNotAllowed;
use App\Exceptions\PaymentNotAllowed;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ResolveDisputeRequest;
use App\Models\Dispute;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * F19, admin side: review dispute queue, move tickets to Under Review,
 * and decide on a full/partial refund, warning, suspension, or rejection.
 */
class DisputeController extends Controller
{
    public function index(Request $request): View
    {
        $status = DisputeStatus::tryFrom((string) $request->query('status'));

        $counts = Dispute::query()
            ->selectRaw('status, count(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        $disputes = Dispute::query()
            ->with(['booking.serviceRequest.service', 'booking.customer', 'booking.providerProfile.user', 'raiser'])
            ->withStatus($status)
            ->orderByRaw("CASE WHEN status IN ('open', 'under_review') THEN 0 ELSE 1 END")
            ->latest('opened_at')
            ->paginate(15)
            ->withQueryString();

        return view('admin.disputes.index', [
            'disputes' => $disputes,
            'currentStatus' => $status,
            'counts' => collect(DisputeStatus::cases())
                ->mapWithKeys(fn (DisputeStatus $s) => [$s->value => (int) ($counts[$s->value] ?? 0)]),
        ]);
    }

    public function show(Dispute $dispute): View
    {
        $dispute->load([
            'booking.serviceRequest.service',
            'booking.customer',
            'booking.providerProfile.user',
            'booking.payments.refunds',
            'raiser',
            'resolver',
            'targetUser',
            'evidence.uploader',
            'refunds',
        ]);

        return view('admin.disputes.show', [
            'dispute' => $dispute,
            'settledPayment' => $dispute->booking->settledPayment(),
            'parties' => [
                $dispute->booking->customer,
                $dispute->booking->providerProfile->user,
            ],
            'defaultTargetId' => $dispute->otherParty($dispute->raiser)->id,
        ]);
    }

    public function startReview(Request $request, Dispute $dispute): RedirectResponse
    {
        try {
            $dispute->markUnderReview($request->user());
        } catch (DisputeNotAllowed $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect()
            ->route('admin.disputes.show', $dispute)
            ->with('status', "Dispute #{$dispute->id} is now marked Under Review. Both parties have been notified.");
    }

    public function resolve(ResolveDisputeRequest $request, Dispute $dispute): RedirectResponse
    {
        $action = DisputeResolutionAction::from($request->validated('resolution_action'));
        $target = $request->filled('target_user_id')
            ? User::find($request->integer('target_user_id'))
            : null;
        $refundAmount = $request->filled('refund_amount')
            ? (float) $request->validated('refund_amount')
            : null;
        $suspensionDays = $request->filled('suspension_days')
            ? (int) $request->validated('suspension_days')
            : null;

        try {
            $dispute->resolve(
                $request->user(),
                $action,
                $request->validated('resolution_reason'),
                $refundAmount,
                $target,
                $suspensionDays,
            );
        } catch (DisputeNotAllowed|PaymentNotAllowed|ModerationNotAllowed $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        return redirect()
            ->route('admin.disputes.show', $dispute)
            ->with('status', "Dispute #{$dispute->id} updated: {$dispute->resolutionSummary()}. Both parties have been notified.");
    }
}
