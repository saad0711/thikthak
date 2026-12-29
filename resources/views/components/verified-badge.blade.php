@props(['profile'])

@if ($profile->isVerified())
    <span class="inline-flex items-center rounded-full bg-emerald-100 px-2 py-1 text-xs font-semibold text-emerald-800">Verified provider</span>
@endif
