@extends('layouts.app')

@section('title', 'Revise Quotation — ' . $serviceRequest->title)

@section('content')
    <nav class="text-sm text-stone-500">
        <a href="{{ route('provider.quotations.index') }}" class="hover:text-stone-800">My quotations</a> /
        <a href="{{ route('provider.jobs.show', $serviceRequest) }}" class="hover:text-stone-800">{{ $serviceRequest->title }}</a> /
        <span class="text-stone-800">Revise quotation</span>
    </nav>

    <h1 class="page-title mt-3">Revise Quotation</h1>
    <p class="mt-1 text-sm text-stone-600">Update line items, estimated duration, or validity date for this bid.</p>

    <form method="POST" action="{{ route('provider.quotations.update', $quotation) }}" class="mt-6">
        @csrf
        @method('PUT')
        @include('provider.quotations._form', ['submitLabel' => 'Save revised quotation'])
    </form>
@endsection
