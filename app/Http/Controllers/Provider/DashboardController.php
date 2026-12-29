<?php

namespace App\Http\Controllers\Provider;

use App\Enums\PaymentStatus;
use App\Http\Controllers\Controller;
use App\Models\Payment;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function __invoke(Request $request): View
    {
        $profile = $request->user()->providerProfile;

        return view('provider.dashboard', [
            'user' => $request->user(),
            'profile' => $profile,
            // F7: a summary of upcoming bookings and the reliability score.
            'upcomingBookings' => $profile?->bookings()->upcoming()->count() ?? 0,
            'nextBooking' => $profile?->bookings()->upcoming()->whereNotNull('scheduled_start')->orderBy('scheduled_start')->first(),
            'reliability' => $profile?->reliabilityScore() ?? 100.0,
            // F6 and F8
            'liveOffers' => $profile?->liveOfferCount() ?? 0,
            'earned' => $profile
                ? (float) $profile->payments()->where('status', PaymentStatus::Paid->value)->with('refunds')->get()->sum(fn (Payment $payment) => $payment->providerShare())
                : 0.0,
        ]);
    }
}
