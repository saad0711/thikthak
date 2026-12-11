@extends('layouts.app')

@section('title', 'Get help now')

{{-- F6: an urgent job, sent to the nearest online providers. The first to accept gets it. --}}
@section('content')
    <div class="max-w-2xl">
        <h1 class="page-title">Get help now</h1>
        <p class="mt-1 text-sm text-stone-600">
            We send your job to the nearest verified providers who are online right now,
            {{ config('thikthak.instant.batch_size') }} at a time. The first one to accept gets the job and comes within about
            {{ config('thikthak.instant.arrival_minutes') }} minutes. If nobody accepts within {{ config('thikthak.instant.offer_minutes') }} minutes,
            we try the next providers and then search further away.
        </p>

        <form method="POST" action="{{ route('instant.store') }}" class="card mt-6 space-y-5">
            @csrf

            <div>
                <label for="service_id" class="label">What do you need?</label>
                <select id="service_id" name="service_id" class="input" required>
                    <option value="">Choose a service</option>
                    @foreach ($servicesByCategory as $categoryName => $services)
                        <optgroup label="{{ $categoryName }}">
                            @foreach ($services as $service)
                                <option value="{{ $service->id }}" @selected((string) old('service_id', $selectedService) === (string) $service->id)>{{ $service->name }}</option>
                            @endforeach
                        </optgroup>
                    @endforeach
                </select>
                @error('service_id')
                    <p class="field-error">{{ $message }}</p>
                @enderror
            </div>

            <x-select label="Where?" name="area_name" :options="array_combine($areas, $areas)" :value="$defaultArea" placeholder="Choose your area" required />

            <x-textarea label="What's wrong?" name="description" rows="3" maxlength="2000" required
                        hint="A sentence or two helps the provider bring the right tools." />

            <div class="flex flex-wrap items-center gap-3">
                <button type="submit" class="btn-primary">Find a provider now</button>
                <a href="{{ route('providers.index') }}" class="link text-sm">Not urgent? Book a slot instead</a>
            </div>
        </form>
    </div>
@endsection
