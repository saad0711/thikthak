@extends('layouts.app')

@section('title', 'Find providers near you')

{{-- F2: providers whose service radius covers the customer's location, nearest first. --}}
@section('content')
    <link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css">

    <div>
        <h1 class="page-title">Find providers near you</h1>
        <p class="mt-1 text-sm text-stone-600">Choose your area or use your location. We list the providers whose service area covers it, nearest first.</p>
    </div>

    <form id="discover-form" method="GET" action="{{ route('providers.index') }}" class="card mt-6 grid items-end gap-4 md:grid-cols-[1fr_1fr_auto]">
        <input type="hidden" name="view" value="{{ $view }}">
        <input type="hidden" name="lat" id="lat" value="{{ ($location['pinned'] ?? false) ? $location['latitude'] : '' }}">
        <input type="hidden" name="lng" id="lng" value="{{ ($location['pinned'] ?? false) ? $location['longitude'] : '' }}">

        <x-select label="Your area" name="area" :options="array_combine($areas, $areas)"
                  :value="$location['area'] ?? null" placeholder="Choose an area" />

        @if ($service)
            <input type="hidden" name="service" value="{{ $service->id }}">
            <div>
                <span class="label">Service</span>
                <p class="input flex items-center justify-between bg-stone-50">
                    <span>{{ $service->name }}</span>
                    <a href="{{ route('providers.index', array_filter(['area' => $location['area'] ?? null, 'view' => $view])) }}" class="link text-xs">Any service</a>
                </p>
            </div>
        @else
            <x-select label="Category" name="category" :options="$categories" :value="$categoryId" placeholder="All categories" />
        @endif

        <div class="flex flex-wrap gap-2">
            <button type="submit" class="btn-primary">Search</button>
            <button type="button" id="use-my-location" class="btn-secondary">Use my location</button>
        </div>

        @if ($errors->has('lat') || $errors->has('lng'))
            <p class="field-error md:col-span-3">{{ $errors->first('lat') ?: $errors->first('lng') }}</p>
        @endif
        <p id="location-error" class="field-error hidden md:col-span-3"></p>
    </form>

    @if (! $location)
        <div class="card mt-6 text-center text-sm text-stone-600">
            Choose your area, or press <strong>Use my location</strong>, to see the providers who come to you.
        </div>
    @else
        <div class="mt-6 flex flex-wrap items-center justify-between gap-3">
            <p class="text-sm text-stone-700">
                <strong>{{ $results->total() }} {{ Str::plural('provider', $results->total()) }}</strong>
                {{ $results->total() === 1 ? 'covers' : 'cover' }} {{ $location['label'] }}{{ $service ? ' for '.$service->name : '' }}.
            </p>

            <nav class="flex rounded-lg border border-stone-300 bg-white p-0.5 text-sm" aria-label="Show results as">
                @foreach (['list' => 'List', 'map' => 'Map'] as $mode => $label)
                    <a href="{{ request()->fullUrlWithQuery(['view' => $mode, 'page' => null]) }}"
                       @class(['rounded-md px-3 py-1', 'bg-teal-700 text-white' => $view === $mode, 'text-stone-700 hover:bg-stone-100' => $view !== $mode])>{{ $label }}</a>
                @endforeach
            </nav>
        </div>

        @if ($view === 'map')
            <div class="card mt-4 p-3">
                <div id="providers-map" class="w-full rounded-lg" style="height: 480px;"></div>
                <p class="hint mt-2">Click the map to search from that spot. Provider pins are approximate (about 1 km), to keep their exact location private.</p>
            </div>
        @endif

        {{-- F3: the compare bar. The checkboxes on each result belong to this form. --}}
        @if ($results->total() >= \App\Http\Controllers\ProviderComparisonController::MIN)
            <form id="compare-form" method="GET" action="{{ route('providers.compare') }}"
                  class="sticky top-2 z-10 mt-4 flex flex-wrap items-center justify-between gap-3 rounded-xl border border-teal-200 bg-teal-50 px-4 py-3 text-sm">
                @if ($service)
                    <input type="hidden" name="service" value="{{ $service->id }}">
                @endif
                <span id="compare-count" class="text-teal-900">Tick 2 to 4 providers to compare them side by side.</span>
                <button type="submit" id="compare-button" class="btn-primary" disabled>Compare selected</button>
            </form>
        @endif

        <div class="mt-4 space-y-3">
            @forelse ($results as $result)
                @php($profile = $result->profile)
                <article class="card flex flex-wrap items-start gap-4 p-5">
                    @if ($profile->photo_path)
                        <img src="{{ $profile->photoUrl() }}" alt="" class="size-16 rounded-full object-cover">
                    @else
                        <span class="flex size-16 items-center justify-center rounded-full bg-teal-100 text-lg font-semibold text-teal-800">{{ $profile->user->initials() }}</span>
                    @endif

                    <div class="min-w-0 flex-1">
                        <h2 class="font-semibold text-stone-900">
                            <a href="{{ route('providers.show', $profile) }}" class="hover:text-teal-700">{{ $profile->user->name }}</a>
                        </h2>
                        <p class="mt-0.5 text-sm text-stone-600">
                            <span class="font-semibold text-teal-700">{{ $result->distanceLabel() }} away</span>
                            · Based in {{ $profile->area_name }} · Travels up to {{ $profile->radius_km }} km
                        </p>
                        <p class="mt-0.5 text-xs text-stone-500">
                            @if ($profile->years_experience !== null)
                                {{ $profile->years_experience }} {{ Str::plural('year', $profile->years_experience) }} of experience ·
                            @endif
                            {{-- F10: the average rating from visible reviews. --}}
                            @php($rating = $profile->averageRating())
                            {{ $rating !== null ? number_format($rating, 1).'/5 rating' : 'No ratings yet' }}
                        </p>

                        @if ($profile->services->isNotEmpty())
                            <ul class="mt-3 flex flex-wrap gap-2">
                                @foreach ($profile->services->take(4) as $offered)
                                    @php($matches = ($service && $offered->id === $service->id) || ($categoryId && $offered->service_category_id === $categoryId))
                                    <li @class(['rounded-full px-2.5 py-1 text-xs', 'bg-teal-700 text-white' => $matches, 'bg-stone-100 text-stone-700' => ! $matches])>
                                        {{ $offered->name }} · {{ \App\Support\Money::bdt($offered->pivot->price) }}
                                    </li>
                                @endforeach
                                @if ($profile->services->count() > 4)
                                    <li class="px-1 py-1 text-xs text-stone-500">+{{ $profile->services->count() - 4 }} more</li>
                                @endif
                            </ul>
                        @endif
                    </div>

                    <div class="flex flex-col gap-2">
                        @auth
                            @if (auth()->user()->isCustomer())
                                <a href="{{ route('bookings.create', ['providerProfile' => $profile, 'service' => $service?->id]) }}" class="btn-primary">Book a slot</a>
                            @endif
                        @else
                            <a href="{{ route('login') }}" class="btn-primary">Log in to book</a>
                        @endauth
                        <a href="{{ route('providers.show', $profile) }}" class="btn-secondary">View profile</a>
                        {{-- F3: tick 2–4 providers, then compare them side by side. --}}
                        <label class="flex items-center gap-2 text-sm text-stone-700">
                            <input type="checkbox" name="providers[]" value="{{ $profile->id }}" form="compare-form" class="compare-pick rounded border-stone-300">
                            Compare
                        </label>
                    </div>
                </article>
            @empty
                <div class="card text-center text-sm text-stone-600">
                    No providers cover {{ $location['label'] }} yet{{ $service || $categoryId ? ' for this service' : '' }}.
                    Try a nearby area{{ $service || $categoryId ? ' or a different service' : '' }}.
                </div>
            @endforelse
        </div>

        <div class="mt-6">{{ $results->links() }}</div>
    @endif

    <script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>
    <script>
        (function () {
            var form = document.getElementById('discover-form');
            var latInput = document.getElementById('lat');
            var lngInput = document.getElementById('lng');
            var areaSelect = document.getElementById('area');
            var errorBox = document.getElementById('location-error');

            // Search from a point: the pin replaces the area.
            function searchFrom(lat, lng) {
                latInput.value = lat.toFixed(6);
                lngInput.value = lng.toFixed(6);
                areaSelect.value = '';
                form.submit();
            }

            // Picking an area replaces any earlier pin.
            areaSelect.addEventListener('change', function () {
                latInput.value = '';
                lngInput.value = '';
            });

            document.getElementById('use-my-location').addEventListener('click', function () {
                if (!navigator.geolocation) {
                    errorBox.textContent = 'Your browser cannot share your location. Choose your area instead.';
                    errorBox.classList.remove('hidden');
                    return;
                }
                navigator.geolocation.getCurrentPosition(
                    function (position) { searchFrom(position.coords.latitude, position.coords.longitude); },
                    function () {
                        errorBox.textContent = 'We could not get your location. Choose your area instead.';
                        errorBox.classList.remove('hidden');
                    }
                );
            });

            // F3: allow 2–4 ticked providers.
            var picks = document.querySelectorAll('.compare-pick');
            var compareButton = document.getElementById('compare-button');
            var compareCount = document.getElementById('compare-count');
            function updateCompare() {
                var ticked = Array.prototype.filter.call(picks, function (box) { return box.checked; }).length;
                picks.forEach(function (box) { box.disabled = !box.checked && ticked >= 4; });
                if (compareButton) {
                    compareButton.disabled = ticked < 2;
                    compareCount.textContent = ticked === 0
                        ? 'Tick 2 to 4 providers to compare them side by side.'
                        : ticked + ' selected' + (ticked < 2 ? ', tick at least one more.' : (ticked >= 4 ? ' (the most you can compare).' : '.'));
                }
            }
            picks.forEach(function (box) { box.addEventListener('change', updateCompare); });

            var mapBox = document.getElementById('providers-map');
            if (!mapBox || typeof L === 'undefined') {
                return;
            }

            var here = @json($location ? [$location['latitude'], $location['longitude']] : null);
            var points = @json($mapPoints);

            var map = L.map(mapBox).setView(here, 13);
            L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', {
                maxZoom: 19,
                attribution: '&copy; OpenStreetMap contributors'
            }).addTo(map);

            // The customer's own location, drawn as a ring so it stands out from the provider pins.
            L.circleMarker(here, { radius: 9, color: '#0f766e', weight: 3, fillColor: '#ffffff', fillOpacity: 1 })
                .addTo(map)
                .bindPopup('You are searching from here');

            var bounds = [here];
            points.forEach(function (point) {
                if (!point.position) {
                    return;
                }
                var popup = document.createElement('div');
                var name = document.createElement('a');
                name.href = point.url;
                name.textContent = point.name;
                name.style.fontWeight = '600';
                var distance = document.createElement('div');
                distance.textContent = point.distance + ' away';
                popup.append(name, distance);

                L.marker(point.position).addTo(map).bindPopup(popup);
                bounds.push(point.position);
            });

            if (bounds.length > 1) {
                map.fitBounds(bounds, { padding: [40, 40], maxZoom: 14 });
            }

            map.on('click', function (e) {
                var point = e.latlng.wrap();
                searchFrom(point.lat, point.lng);
            });
        })();
    </script>
@endsection
