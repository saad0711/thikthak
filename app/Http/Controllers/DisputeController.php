<?php

namespace App\Http\Controllers;

use App\Enums\DisputeStatus;
use App\Exceptions\DisputeNotAllowed;
use App\Http\Requests\Disputes\StoreDisputeEvidenceRequest;
use App\Http\Requests\Disputes\StoreDisputeRequest;
use App\Models\Booking;
use App\Models\Dispute;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/**
 * F19: Customer and provider dispute submission, tracking and evidence uploads.
 */
class DisputeController extends Controller
{
    public function index(Request $request): View
    {
        $status = DisputeStatus::tryFrom((string) $request->query('status'));

        $disputes = Dispute::query()
            ->involving($request->user())
            ->with(['booking.serviceRequest.service', 'booking.customer', 'booking.providerProfile.user', 'raiser'])
            ->withStatus($status)
            ->latest('opened_at')
            ->latest('id')
            ->paginate(10)
            ->withQueryString();

        return view('disputes.index', [
            'disputes' => $disputes,
            'currentStatus' => $status,
        ]);
    }

    public function create(Booking $booking): View
    {
        Gate::authorize('create', [Dispute::class, $booking]);

        return view('disputes.create', [
            'booking' => $booking->load(['serviceRequest.service', 'customer', 'providerProfile.user', 'payments']),
        ]);
    }

    public function store(StoreDisputeRequest $request, Booking $booking): RedirectResponse
    {
        try {
            $dispute = Dispute::submit(
                $booking,
                $request->user(),
                $request->validated('reason'),
                $request->file('evidence', []),
                $request->validated('evidence_description'),
            );
        } catch (DisputeNotAllowed $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        return redirect()
            ->route('disputes.show', $dispute)
            ->with('status', "Dispute #{$dispute->id} has been opened. Both parties have been notified and payout for this booking is frozen until review completes.");
    }

    public function show(Dispute $dispute): View
    {
        Gate::authorize('view', $dispute);

        return view('disputes.show', [
            'dispute' => $dispute->load([
                'booking.serviceRequest.service',
                'booking.customer',
                'booking.providerProfile.user',
                'booking.payments',
                'raiser',
                'resolver',
                'targetUser',
                'evidence.uploader',
                'refunds',
            ]),
        ]);
    }

    public function storeEvidence(StoreDisputeEvidenceRequest $request, Dispute $dispute): RedirectResponse
    {
        try {
            $dispute->addEvidence(
                $request->user(),
                $request->file('file'),
                $request->validated('description'),
            );
        } catch (DisputeNotAllowed $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect()
            ->route('disputes.show', $dispute)
            ->with('status', 'Evidence uploaded and the other party has been notified.');
    }
}
