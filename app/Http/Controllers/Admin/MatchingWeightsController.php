<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\UpdateMatchingWeightsRequest;
use App\Models\DispatchOffer;
use App\Models\MatchingWeights;
use App\Models\ServiceRequest;
use App\Services\SmartMatcher;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * F18: Allows the administrator to configure Smart Matching weights and
 * inspect live provider ranking and score breakdowns.
 */
class MatchingWeightsController extends Controller
{
    public function edit(Request $request, SmartMatcher $matcher): View
    {
        $weights = MatchingWeights::current()->load('updatedBy');
        $normalized = $weights->normalizedWeights();

        $sampleRequests = ServiceRequest::query()
            ->with('service')
            ->latest('id')
            ->take(20)
            ->get();

        $selectedRequestId = $request->integer('request');
        $selectedRequest = $selectedRequestId > 0
            ? ServiceRequest::query()->with('service')->find($selectedRequestId)
            : $sampleRequests->first();

        $rankedCandidates = $selectedRequest
            ? $matcher->rankForRequest($selectedRequest, weights: $weights)
            : collect();

        $recentDispatches = DispatchOffer::query()
            ->with(['serviceRequest.service', 'providerProfile.user', 'matchingWeights'])
            ->latest('id')
            ->take(10)
            ->get();

        return view('admin.matching.edit', [
            'weights' => $weights,
            'normalized' => $normalized,
            'sampleRequests' => $sampleRequests,
            'selectedRequest' => $selectedRequest,
            'rankedCandidates' => $rankedCandidates,
            'recentDispatches' => $recentDispatches,
        ]);
    }

    public function update(UpdateMatchingWeightsRequest $request): RedirectResponse
    {
        MatchingWeights::create([
            ...$request->validated(),
            'updated_by' => $request->user()->getKey(),
        ]);

        return redirect()
            ->route('admin.matching.edit')
            ->with('status', 'Smart matching weights updated. Future rankings and dispatches will use the new weights.');
    }

    public function reset(Request $request): RedirectResponse
    {
        MatchingWeights::create([
            ...MatchingWeights::defaults(),
            'updated_by' => $request->user()->getKey(),
        ]);

        return redirect()
            ->route('admin.matching.edit')
            ->with('status', 'Smart matching weights reset to defaults.');
    }
}
