<?php

namespace App\Http\Controllers\Provider;

use App\Http\Controllers\Controller;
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
        ]);
    }
}
