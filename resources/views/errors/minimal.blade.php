{{-- Laravel's own error pages (403, 404, 419, 429, 500, 503) all use this one. No database here, in case that is what failed. --}}
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title') · ThikThak</title>
    @if (file_exists(public_path('build/manifest.json')) || file_exists(public_path('hot')))
        @fonts
        @vite('resources/css/app.css')
    @endif
</head>
<body class="flex min-h-screen items-center justify-center bg-stone-50 px-4 text-stone-800 antialiased">
    <main class="card w-full max-w-md text-center">
        <p class="text-sm font-semibold text-teal-700">ThikThak</p>
        <p class="mt-4 text-4xl font-semibold tabular-nums text-stone-900">@yield('code')</p>
        <h1 class="mt-2 text-lg">@yield('message')</h1>
        <a href="{{ url('/') }}" class="btn-primary mt-6">Go to the home page</a>
    </main>
</body>
</html>
