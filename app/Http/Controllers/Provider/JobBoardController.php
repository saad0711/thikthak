<?php

namespace App\Http\Controllers\Provider;

use App\Http\Controllers\Controller;
use App\Models\ServiceRequest;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\View\View;

/**
 * F5: Job board where providers browse open/quoted customer requests
 * matching their offered services and service area.
 */
class JobBoardController extends Controller
{
    public function index(Request $request): View
    {
        $profile = $request->user()->providerProfile;
        $showAll = $request->query('scope') === 'all';
        $search = trim((string) $request->query('q', ''));

        $serviceIds = $profile->services()->pluck('services.id');
        $hasProfileSetup = $serviceIds->isNotEmpty() && ($profile->hasServiceArea() || filled($profile->area_name));

        $query = ServiceRequest::query()
            ->acceptingQuotes()
            ->with(['service.category', 'customer'])
            ->withCount(['quotations as active_quotes_count' => fn ($q) => $q->active()])
            ->latest();

        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $q->where('title', 'like', "%{$search}%")
                    ->orWhere('description', 'like', "%{$search}%")
                    ->orWhere('area_name', 'like', "%{$search}%");
            });
        }

        if (! $showAll) {
            if ($serviceIds->isEmpty()) {
                $query->whereRaw('1 = 0');
            } else {
                $query->whereIn('service_id', $serviceIds);
            }
        }

        $candidates = $query->get();

        if (! $showAll) {
            $candidates = $candidates->filter(fn (ServiceRequest $sr) => $sr->isWithinProviderArea($profile))->values();
        }

        $perPage = 10;
        $page = max(1, $request->integer('page', 1));
        $pageItems = $candidates->forPage($page, $perPage)->values();

        $requests = new LengthAwarePaginator(
            $pageItems,
            $candidates->count(),
            $perPage,
            $page,
            ['path' => $request->url(), 'query' => $request->query()]
        );

        $myQuotes = $profile->quotations()
            ->whereIn('service_request_id', $pageItems->pluck('id'))
            ->latest()
            ->get()
            ->unique('service_request_id')
            ->keyBy('service_request_id');

        return view('provider.jobs.index', [
            'profile' => $profile,
            'serviceRequests' => $requests,
            'myQuotes' => $myQuotes,
            'showAll' => $showAll,
            'search' => $search,
            'hasProfileSetup' => $hasProfileSetup,
        ]);
    }

    public function show(Request $request, ServiceRequest $serviceRequest): View
    {
        $profile = $request->user()->providerProfile;

        $existingQuote = $profile->quotations()
            ->with('items')
            ->where('service_request_id', $serviceRequest->id)
            ->latest()
            ->first();

        abort_unless($serviceRequest->canAcceptQuotes() || $existingQuote !== null, 404);

        return view('provider.jobs.show', [
            'profile' => $profile,
            'serviceRequest' => $serviceRequest->load(['service.category', 'customer', 'photos' => fn ($q) => $q->orderBy('sort_order')->orderBy('id')]),
            'existingQuote' => $existingQuote,
            'activeQuote' => $profile->activeQuoteFor($serviceRequest)?->load('items'),
        ]);
    }
}
