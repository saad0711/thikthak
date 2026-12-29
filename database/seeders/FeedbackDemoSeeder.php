<?php

namespace Database\Seeders;

use App\Enums\DisputeStatus;
use App\Enums\PaymentStatus;
use App\Exceptions\PayoutNotAllowed;
use App\Models\Booking;
use App\Models\Payment;
use App\Models\ProviderProfile;
use App\Models\Review;
use Illuminate\Database\Seeder;

/**
 * Demo reviews (F10), payout requests (F16) and one open dispute (F19) on the
 * past jobs from AnalyticsDemoSeeder, so those pages have something to show.
 * The same data every run.
 */
class FeedbackDemoSeeder extends Seeder
{
    private const COMMENTS = [
        'On time, polite and explained everything clearly.',
        'Good work at a fair price. I would book again.',
        'Came a little late, but the job was done well.',
        'Very professional. Cleaned up afterwards too.',
        'Solved the problem quickly.',
    ];

    public function run(): void
    {
        if (Review::query()->exists()) {
            return;
        }

        $paid = Payment::query()
            ->where('status', PaymentStatus::Paid->value)
            ->whereHas('booking', fn ($query) => $query->whereNotNull('customer_confirmed_at'))
            ->with('booking')
            ->orderBy('id')
            ->get();

        // Leave every third job without a review, so there are some to try it on.
        foreach ($paid->values() as $index => $payment) {
            if ($index % 3 === 2) {
                continue;
            }

            $review = $payment->booking->review()->create([
                'customer_id' => $payment->customer_id,
                'provider_profile_id' => $payment->provider_profile_id,
                'quality_score' => 4 + $index % 2,
                'punctuality_score' => 3 + $index % 3,
                'value_score' => 5 - $index % 2,
                'comment' => self::COMMENTS[$index % count(self::COMMENTS)],
            ]);
            $review->forceFill(['created_at' => $payment->settled_at->copy()->addHours(3)])->save();
        }

        ProviderProfile::query()->orderBy('id')->get()->each(function (ProviderProfile $provider) {
            try {
                $provider->requestPayout((float) config('thikthak.payouts.minimum'), '01700000000');
            } catch (PayoutNotAllowed) {
                // Not enough available yet.
            }
        });

        $recent = Booking::query()
            ->whereIn('id', $paid->pluck('booking_id'))
            ->latest('completed_at')
            ->first();

        if ($recent !== null && $recent->isWithinDisputeWindow()) {
            $recent->disputes()->create([
                'raised_by' => $recent->customer_id,
                'reason' => 'The same problem came back the next day, and the provider has not answered my messages.',
                'status' => DisputeStatus::Open,
                'opened_at' => now()->subHours(5),
            ]);
        }
    }
}
