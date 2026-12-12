<?php

namespace Database\Seeders;

use App\Enums\QuotationStatus;
use App\Enums\QuoteItemType;
use App\Models\ProviderProfile;
use App\Models\Quotation;
use App\Models\ServiceRequest;
use App\Models\User;
use Illuminate\Database\Seeder;

/**
 * F5 demo data: marks demo provider as verified and seeds sample itemized quotations.
 */
class QuotationSeeder extends Seeder
{
    public function run(): void
    {
        $provider = User::query()->where('email', 'provider@thikthak.test')->first();

        if (! $provider || ! $provider->providerProfile) {
            return;
        }

        $profile = $provider->providerProfile;
        if (! $profile->isVerified()) {
            $profile->update(['verified_at' => now()]);
        }

        $acRequest = ServiceRequest::query()->where('title', 'Bedroom AC is not cooling')->first();
        $pipeRequest = ServiceRequest::query()->where('title', 'Leak under the kitchen sink')->first();

        if ($pipeRequest && ! $profile->quotations()->where('service_request_id', $pipeRequest->id)->exists()) {
            $quote = $profile->quotations()->create([
                'service_request_id' => $pipeRequest->id,
                'status' => QuotationStatus::Pending,
                'duration_hours' => 1.5,
                'valid_until' => today()->addDays(5),
                'notes' => 'Includes replacing the faulty P-trap washer and pressure testing.',
                'submitted_at' => now(),
            ]);

            $quote->items()->createMany([
                ['type' => QuoteItemType::Labour, 'description' => 'Plumber visit & leak repair', 'quantity' => 1, 'unit_price' => 450],
                ['type' => QuoteItemType::Materials, 'description' => 'PVC joint & seal kit', 'quantity' => 1, 'unit_price' => 150],
            ]);

            if ($pipeRequest->status->value === 'open') {
                $pipeRequest->transitionTo(\App\Enums\ServiceRequestStatus::Quoted);
            }
        }

        // Leave Bedroom AC request untouched / open for the demo provider to quote on interactively,
        // or check ProviderProfileSeeder count. No duplicate rows if re-seeded.
        if ($acRequest && ! Quotation::where('service_request_id', $acRequest->id)->exists()) {
            // Keep open on job board so demo provider can submit a fresh quote right away.
        }
    }
}
