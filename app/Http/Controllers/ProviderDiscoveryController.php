<?php

namespace App\Http\Controllers;

use App\Http\Requests\DiscoverProvidersRequest;
use App\Models\ServiceCategory;
use App\Services\NearbyProvider;
use App\Services\ProviderDiscovery;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\View\View;

/**
 * F2: anyone can find the providers who cover a location, as a list or on a map.
 * Booking one (F7) needs a customer account.
 */
class ProviderDiscoveryController extends Controller
{
    public function __construct(
        private readonly ProviderDiscovery $discovery,
    ) {}

    public function index(DiscoverProvidersRequest $request): View
    {
        $location = $request->location();
        $service = $request->service();
        $categoryId = $service ? null : ($request->integer('category') ?: null);

        $results = $location
            ? $this->discovery->near($location['latitude'], $location['longitude'], $categoryId, $service?->id)
            : collect();

        $perPage = (int) config('thikthak.discovery.per_page');
        $page = LengthAwarePaginator::resolveCurrentPage();
        $view = $request->input('view') === 'map' ? 'map' : 'list';

        return view('providers.index', [
            'location' => $location,
            'service' => $service,
            'categoryId' => $categoryId,
            'view' => $view,
            'results' => new LengthAwarePaginator(
                $results->forPage($page, $perPage)->values(),
                $results->count(),
                $perPage,
                $page,
                ['path' => $request->url(), 'query' => $request->query()],
            ),
            // The map shows every result at once; the list below it is paginated.
            'mapPoints' => $view !== 'map' ? collect() : $results->map(fn (NearbyProvider $result) => [
                'name' => $result->profile->user->name,
                'position' => $result->profile->approximateLocation(),
                'distance' => $result->distanceLabel(),
                'url' => route('providers.show', $result->profile),
            ])->values(),
            'categories' => ServiceCategory::query()->active()->ordered()->pluck('name', 'id'),
            'areas' => array_keys(config('thikthak.areas')),
        ]);
    }
}
