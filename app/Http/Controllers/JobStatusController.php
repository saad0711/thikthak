<?php
namespace App\Http\Controllers;
use App\Http\Requests\UpdateJobStatusRequest;
use App\Models\Booking;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;
class JobStatusController extends Controller
{
    public function show(Booking $booking): View { $this->ensureParticipant($booking); return view('bookings.show', ['booking' => $booking->load('providerProfile.user', 'updates', 'payment', 'review')]); }
    public function update(UpdateJobStatusRequest $request, Booking $booking): RedirectResponse
    {
        abort_unless($booking->provider_profile_id === $request->user()->providerProfile?->id, 403);
        $data = $request->validated();
        if ($data['status'] === 'in_progress') abort_unless($booking->verifyStartCode($data['start_code'] ?? ''), 422, 'The job start code is incorrect.');
        $booking->transitionTo($data['status'], $data['note'] ?? null);
        return back()->with('success', 'Job status updated.');
    }
    public function confirm(Booking $booking): RedirectResponse
    {
        abort_unless($booking->customer_id === request()->user()->id, 403);
        abort_unless($booking->status === 'completed', 422, 'Only completed jobs can be confirmed.');
        $booking->update(['customer_confirmed_at' => now()]);
        return back()->with('success', 'Job completion confirmed.');
    }
    private function ensureParticipant(Booking $booking): void { $user = request()->user(); abort_unless($user && ($booking->customer_id === $user->id || $booking->provider_profile_id === $user->providerProfile?->id), 403); }
}
