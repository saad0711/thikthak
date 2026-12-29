@extends('layouts.app')

@section('title', 'My Profile')

@section('content')
<div class="mx-auto max-w-3xl space-y-6">

    <div class="flex items-center justify-between">
        <h1 class="page-title">My Profile</h1>
        <a href="{{ route('providers.show', $profile) }}" class="link">View my public page</a>
    </div>

    {{-- Success message --}}
    @if (session('success'))
        <div class="bg-emerald-100 border border-emerald-300 text-emerald-800 p-3 rounded">
            {{ session('success') }}
        </div>
    @endif

    {{-- Validation errors (the same message is shown only once) --}}
    @if ($errors->any())
        <div class="bg-rose-100 border border-rose-300 text-rose-800 p-3 rounded">
            <p class="font-semibold">Please fix these problems:</p>
            <ul class="list-disc ml-5">
                @foreach (collect($errors->all())->unique() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    @include('provider.profile.partials.completeness')
    @include('provider.profile.partials.basic')
    @include('provider.profile.partials.services')
    @include('provider.profile.partials.area')
    @include('provider.profile.partials.certifications')
    @include('provider.profile.partials.portfolio')

</div>
@endsection
