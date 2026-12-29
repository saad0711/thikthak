@extends('layouts.app')

@section('title', 'Edit certification')

@section('content')
<div class="mx-auto max-w-xl space-y-6">

    <h1 class="page-title">Edit certification</h1>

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

    <form method="POST" action="{{ route('provider.certifications.update', $certification) }}" enctype="multipart/form-data"
          class="card space-y-3">
        @csrf
        @method('PUT')

        <div>
            <label for="title" class="label">Title</label>
            <input type="text" id="title" name="title" maxlength="100"
                   value="{{ old('title', $certification->title) }}" class="input">
        </div>
        <div>
            <label for="issuer" class="label">Issued by</label>
            <input type="text" id="issuer" name="issuer" maxlength="100"
                   value="{{ old('issuer', $certification->issuer) }}" class="input">
        </div>
        <div>
            <label for="year" class="label">Year (1970 to {{ date('Y') }})</label>
            <input type="number" id="year" name="year" min="1970" max="{{ date('Y') }}"
                   value="{{ old('year', $certification->year) }}" class="input max-w-32">
        </div>
        <div>
            @if ($certification->file_path)
                <p class="text-sm mb-1">
                    Current file:
                    <a href="{{ route('provider.certifications.file', $certification) }}" target="_blank" class="link">View file</a>
                </p>
            @endif
            <label for="file" class="label">
                {{ $certification->file_path ? 'Replace the file (optional)' : 'Certificate file (optional)' }}
                : JPG, PNG, WebP or PDF, up to 2 MB
            </label>
            <input type="file" id="file" name="file" accept=".jpg,.jpeg,.png,.webp,.pdf">
        </div>

        <div class="flex items-center gap-4">
            <button type="submit" class="btn-primary">Save changes</button>
            <a href="{{ route('provider.profile.edit') }}#certifications" class="text-stone-600 hover:underline">Cancel</a>
        </div>
    </form>

</div>
@endsection
