<?php

namespace App\Http\Controllers\Provider;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreVerificationRequest;
use App\Models\VerificationRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;

class VerificationController extends Controller
{
    public function show(): View
    {
        $profile = request()->user()->providerProfile;
        $requests = $profile->verificationRequests()->latest()->get();

        return view('provider.verification.show', compact('profile', 'requests'));
    }

    public function store(StoreVerificationRequest $request): RedirectResponse
    {
        $profile = $request->user()->providerProfile;

        if ($profile->isVerified()) {
            return back()->withErrors(['verification' => 'Your provider account is already verified.']);
        }

        if ($profile->hasPendingVerification()) {
            return back()->withErrors(['verification' => 'You already have a verification request under review.']);
        }

        $folder = 'verifications/'.$profile->id.'/'.now()->format('YmdHis');
        $data = $request->validated();

        $profile->verificationRequests()->create([
            'nid_number' => $data['nid_number'],
            'nid_front_path' => $request->file('nid_front')->store($folder, 'local'),
            'nid_back_path' => $request->file('nid_back')->store($folder, 'local'),
            'extra_document_path' => $request->hasFile('extra_document')
                ? $request->file('extra_document')->store($folder, 'local') : null,
        ]);

        return redirect()->route('provider.verification.show')->with('success', 'Verification request submitted for review.');
    }
}
