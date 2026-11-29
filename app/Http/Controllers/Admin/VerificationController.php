<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\RejectVerificationRequest;
use App\Models\VerificationRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class VerificationController extends Controller
{
    public function index(): View
    {
        $requests = VerificationRequest::with('providerProfile.user')
            ->where('status', VerificationRequest::PENDING)->oldest()->paginate(20);
        return view('admin.verifications.index', compact('requests'));
    }

    public function show(VerificationRequest $verificationRequest): View
    {
        $verificationRequest->load('providerProfile.user', 'reviewer');
        return view('admin.verifications.show', compact('verificationRequest'));
    }

    public function approve(VerificationRequest $verificationRequest): RedirectResponse
    {
        $this->authorize('review', $verificationRequest);
        DB::transaction(fn () => VerificationRequest::whereKey($verificationRequest)->lockForUpdate()->firstOrFail()->approve(request()->user()));
        return redirect()->route('admin.verifications.show', $verificationRequest)->with('success', 'Provider verification approved.');
    }

    public function reject(RejectVerificationRequest $request, VerificationRequest $verificationRequest): RedirectResponse
    {
        $this->authorize('review', $verificationRequest);
        DB::transaction(fn () => VerificationRequest::whereKey($verificationRequest)->lockForUpdate()->firstOrFail()->reject($request->user(), $request->validated('rejection_reason')));
        return redirect()->route('admin.verifications.show', $verificationRequest)->with('success', 'Provider verification rejected.');
    }
}
