@props([
    // Each point: ['label' => '11 Dec', 'value' => 3.0]
    'points' => [],
    // Turns a value into text for the axis and tooltips.
    'format' => null,
    'height' => 200,
])

{{-- F20: a simple bar chart drawn as SVG on the server, so no chart library is needed. --}}
@php
    $format ??= fn ($value) => number_format($value);
    $points = array_values($points);
    $count = max(1, count($points));
    $width = 720;
    $left = 56;
    $bottom = 26;
    $top = 8;
    $plotWidth = $width - $left - 8;
    $plotHeight = $height - $bottom - $top;

    // A "nice" top value for the scale: 1, 2 or 5 times a power of ten.
    $max = max(array_column($points, 'value') ?: [0]);
    $niceMax = 1;
    if ($max > 0) {
        $power = 10 ** floor(log10($max));
        $niceMax = collect([1, 2, 5, 10])->map(fn ($m) => $m * $power)->first(fn ($candidate) => $candidate >= $max);
    }

    $slot = $plotWidth / $count;
    $barWidth = max(2, $slot * 0.7);
    $labelEvery = (int) ceil($count / 7);
@endphp

<svg viewBox="0 0 {{ $width }} {{ $height }}" class="h-auto w-full" role="img" {{ $attributes }}>
    @foreach ([0, 0.25, 0.5, 0.75, 1] as $fraction)
        @php
            $y = $top + $plotHeight * (1 - $fraction);
        @endphp
        <line x1="{{ $left }}" y1="{{ $y }}" x2="{{ $width - 8 }}" y2="{{ $y }}" stroke="#e7e5e4" stroke-width="1" />
        <text x="{{ $left - 8 }}" y="{{ $y + 4 }}" text-anchor="end" font-size="11" fill="#78716c">{{ $format($niceMax * $fraction) }}</text>
    @endforeach

    @foreach ($points as $index => $point)
        @php
            $barHeight = $niceMax > 0 ? $plotHeight * $point['value'] / $niceMax : 0;
            $x = $left + $slot * $index + ($slot - $barWidth) / 2;
        @endphp
        <rect x="{{ round($x, 2) }}" y="{{ round($top + $plotHeight - $barHeight, 2) }}" width="{{ round($barWidth, 2) }}" height="{{ round($barHeight, 2) }}" rx="2" fill="#0f766e">
            <title>{{ $point['label'] }}: {{ $format($point['value']) }}</title>
        </rect>
        @if ($index % $labelEvery === 0)
            <text x="{{ round($left + $slot * $index + $slot / 2, 2) }}" y="{{ $height - 8 }}" text-anchor="middle" font-size="11" fill="#78716c">{{ $point['label'] }}</text>
        @endif
    @endforeach
</svg>
