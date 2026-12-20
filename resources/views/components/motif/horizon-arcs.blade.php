{{-- Up to three thin concentric half-ellipses rising from the bottom edge. Inherits currentColor. --}}
@props(['count' => 2])
@php $count = min(max((int) $count, 1), 3); @endphp
<svg {{ $attributes->class('pointer-events-none') }} viewBox="0 0 1200 600" preserveAspectRatio="xMidYMax slice" fill="none" aria-hidden="true" focusable="false">
    @foreach ([[600, 560], [470, 440], [340, 320]] as $i => [$rx, $ry])
        @break($i >= $count)
        <ellipse cx="600" cy="600" rx="{{ $rx }}" ry="{{ $ry }}" stroke="currentColor" stroke-width="1.5" vector-effect="non-scaling-stroke"></ellipse>
    @endforeach
</svg>
