@extends('layouts.app')

@section('title', 'Book '.$provider->user->name)

{{-- F7: pick a day and a free slot from the provider's schedule (F14), then describe the job. --}}
@section('content')
    <nav class="text-sm text-stone-500">
        <a href="{{ route('providers.index') }}" class="hover:text-stone-800">Find providers</a> /
        <a href="{{ route('providers.show', $provider) }}" class="hover:text-stone-800">{{ $provider->user->name }}</a> /
        <span class="text-stone-800">Book</span>
    </nav>

    <h1 class="page-title mt-3">Book {{ $provider->user->name }}</h1>
    <p class="mt-1 text-sm text-stone-600">Based in {{ $provider->area_name }} · travels up to {{ $provider->radius_km }} km · {{ $provider->slot_minutes }}-minute appointments</p>

    <div class="mt-6 grid gap-6 lg:grid-cols-3">
        <div class="space-y-6 lg:col-span-2">
            {{-- Step 1: service and day. A GET form, so the page reloads with that day's free times. --}}
            <section class="card space-y-4">
                <h2 class="font-semibold">1. Choose the service and day</h2>

                <form method="GET" action="{{ route('bookings.create', $provider) }}" class="flex flex-wrap items-end gap-3">
                    @if (request('again'))
                        <input type="hidden" name="again" value="{{ request('again') }}">
                    @endif
                    @if ($date)
                        <input type="hidden" name="date" value="{{ $date->toDateString() }}">
                    @endif
                    <div class="min-w-60 flex-1">
                        <label for="service" class="label">Service</label>
                        <select id="service" name="service" class="input" onchange="this.form.submit()">
                            @foreach ($services as $offered)
                                <option value="{{ $offered->id }}" @selected($service?->id === $offered->id)>
                                    {{ $offered->name }} — {{ \App\Support\Money::bdt($offered->pivot->price) }}
                                </option>
                            @endforeach
                        </select>
                    </div>
                    <noscript><button type="submit" class="btn-secondary">Change</button></noscript>
                </form>

                @include('bookings._day-strip', [
                    'dayUrl' => fn (string $day) => route('bookings.create', array_filter([
                        'providerProfile' => $provider->id,
                        'service' => $service?->id,
                        'again' => request('again'),
                        'date' => $day,
                    ])),
                ])

                <form method="GET" action="{{ route('bookings.create', $provider) }}" class="flex flex-wrap items-end gap-3 text-sm">
                    <input type="hidden" name="service" value="{{ $service?->id }}">
                    @if (request('again'))
                        <input type="hidden" name="again" value="{{ request('again') }}">
                    @endif
                    <div>
                        <label for="other-day" class="label">Another day</label>
                        <input type="date" id="other-day" name="date" class="input"
                               min="{{ today()->toDateString() }}" max="{{ today()->addDays(config('thikthak.bookings.max_days_ahead'))->toDateString() }}"
                               value="{{ $date?->toDateString() }}">
                    </div>
                    <button type="submit" class="btn-secondary">Show free times</button>
                </form>
            </section>

            {{-- Step 2: time and job details. --}}
            @if ($date)
                <section class="card">
                    <h2 class="font-semibold">2. Pick a time on {{ $date->format('l, j F') }}</h2>

                    @if ($slots === [])
                        <p class="mt-3 text-sm text-stone-600">No free times on this day. Pick another day above.</p>
                    @else
                        <form method="POST" action="{{ route('bookings.store', $provider) }}" class="mt-4 space-y-5">
                            @csrf
                            <input type="hidden" name="service_id" value="{{ $service->id }}">
                            <input type="hidden" name="date" value="{{ $date->toDateString() }}">

                            @include('bookings._slots', ['selected' => null])

                            <x-select label="Where is the job?" name="area_name" :options="array_combine($areas, $areas)"
                                      :value="$draft->area_name" placeholder="Choose your area"
                                      hint="It must be inside the provider's service area." />

                            <x-textarea label="What do you need done?" name="description" rows="4" maxlength="2000"
                                        :value="$draft->description"
                                        hint="For example: the kitchen sink pipe is leaking under the cabinet." />
                            @error('service_id')
                                <p class="field-error">{{ $message }}</p>
                            @enderror

                            <button type="submit" class="btn-primary">Confirm booking</button>
                        </form>
                    @endif
                </section>
            @endif
        </div>

        <aside class="space-y-6">
            <section class="card text-sm">
                <h2 class="font-semibold">Your booking</h2>
                <dl class="mt-3 space-y-2">
                    <div class="flex justify-between gap-3">
                        <dt class="text-stone-500">Service</dt>
                        <dd class="text-right font-medium">{{ $service?->name }}</dd>
                    </div>
                    <div class="flex justify-between gap-3">
                        <dt class="text-stone-500">Price</dt>
                        <dd class="font-medium">{{ \App\Support\Money::bdt($service?->pivot->price) }}</dd>
                    </div>
                    <div class="flex justify-between gap-3">
                        <dt class="text-stone-500">Day</dt>
                        <dd class="font-medium">{{ $date?->format('D, j M') ?? 'Not chosen yet' }}</dd>
                    </div>
                </dl>
            </section>

            <section class="card text-sm text-stone-600">
                <h2 class="font-semibold text-stone-900">Cancelling</h2>
                <p class="mt-2">Free up to {{ \App\Models\Booking::freeCancellationHours() }} hours before the start. You can also move the booking until then.</p>
                <p class="mt-2">Later cancellations are still possible, but they're marked as late.</p>
            </section>
        </aside>
    </div>
@endsection
