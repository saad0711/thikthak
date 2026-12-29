<?php

namespace App\Providers;

use App\Models\DispatchOffer;
use App\Models\ProviderProfile;
use App\Models\Quotation;
use App\Models\ServiceRequestProviderResponse;
use App\Policies\AvailabilityPolicy;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Gate::policy(ProviderProfile::class, AvailabilityPolicy::class);

        // F3 response time: a provider's first quote on a posted job (F5), or their
        // answer to an instant-job offer (F6), is their response to that job.
        Quotation::created(function (Quotation $quotation) {
            ServiceRequestProviderResponse::record(
                $quotation->service_request_id,
                $quotation->provider_profile_id,
                $quotation->serviceRequest->created_at,
            );
        });

        DispatchOffer::saved(function (DispatchOffer $offer) {
            if ($offer->wasChanged('responded_at') && $offer->responded_at !== null && $offer->sent_at !== null) {
                ServiceRequestProviderResponse::record($offer->service_request_id, $offer->provider_profile_id, $offer->sent_at);
            }
        });

        // Login attempts: 5 per minute for each email + IP pair. The 6th gets HTTP 429.
        RateLimiter::for('login', function (Request $request) {
            return Limit::perMinute(5)->by(Str::lower((string) $request->input('email')).'|'.$request->ip());
        });
    }
}
