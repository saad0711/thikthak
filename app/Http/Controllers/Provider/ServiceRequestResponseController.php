<?php

namespace App\Http\Controllers\Provider;

use App\Http\Controllers\Controller;
use App\Models\ServiceRequest;
use App\Models\ServiceRequestProviderResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class ServiceRequestResponseController extends Controller
{
    public function index(Request $request): View
    {
        $profile = $request->user()->providerProfile;
        abort_unless($profile, 403);
        $responses = $profile->serviceRequestResponses()
            ->with(['serviceRequest.service', 'serviceRequest.customer'])
            ->whereHas('serviceRequest', fn ($query) => $query->where('status', 'open'))
            ->latest('made_available_at')
            ->paginate(15);

        return view('provider.requests.index', compact('responses'));
    }

    public function respond(Request $request, ServiceRequest $serviceRequest): RedirectResponse
    {
        $profile = $request->user()->providerProfile;
        abort_unless($profile, 403);

        DB::transaction(function () use ($profile, $serviceRequest) {
            $response = ServiceRequestProviderResponse::query()
                ->where('service_request_id', $serviceRequest->id)
                ->where('provider_profile_id', $profile->id)
                ->lockForUpdate()
                ->firstOrFail();

            abort_unless($serviceRequest->status->value === 'open', 422, 'This request is no longer open for responses.');
            $response->recordFirstResponse();
        });

        return back()->with('success', 'Your response was recorded. The customer will see it when quotations are available.');
    }
}
