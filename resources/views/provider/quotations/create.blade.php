@extends('layouts.app')

@section('title', 'Submit Quotation — ' . $serviceRequest->title)

@section('content')
    <nav class="text-sm text-stone-500">
        <a href="{{ route('provider.jobs.index') }}" class="hover:text-stone-800">Job board</a> /
        <a href="{{ route('provider.jobs.show', $serviceRequest) }}" class="hover:text-stone-800">{{ $serviceRequest->title }}</a> /
        <span class="text-stone-800">Submit quotation</span>
    </nav>

    <h1 class="page-title mt-3">Submit Itemized Quotation</h1>
    <p class="mt-1 text-sm text-stone-600">Provide clear line items so the customer can review and accept your offer.</p>

    <form method="POST" action="{{ route('provider.quotations.store', $serviceRequest) }}" class="mt-6">
        @csrf
        @include('provider.quotations._form', ['submitLabel' => 'Submit quotation'])
    </form>
@endsection
