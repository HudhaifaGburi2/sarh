{{--
    The office on a small map of Iraq (resources/data/maps/iraq.json), linking to Google Maps:
    a static picture instead of a heavy embed. label: the city line under the pin.
--}}
@props(['latitude', 'longitude', 'href', 'label' => null])
@php
    $map = \App\Support\MapProjection::load('iraq');
    $point = $map->project((float) $latitude, (float) $longitude);
    $iraq = \App\Support\Countries::numeric('IRQ');
@endphp
<a href="{{ $href }}" target="_blank" rel="noopener" data-office-map
    {{ $attributes->class('group/map theme-dark relative block overflow-hidden rounded-md bg-navy-900 text-ink') }}>
    <svg viewBox="0 0 {{ $map->width }} {{ $map->height }}" class="block h-auto w-full" aria-hidden="true" focusable="false">
        <g class="fill-navy-800 stroke-navy-900" stroke-width="1.5" stroke-linejoin="round">
            @foreach ($map->paths() as $id => $path)
                <path d="{{ $path }}" @class(['fill-navy-700' => (string) $id === $iraq])></path>
            @endforeach
        </g>
        @if ($point)
            <circle cx="{{ $point[0] }}" cy="{{ $point[1] }}" r="18" class="map-origin-ring fill-none stroke-amber-500" stroke-width="2"></circle>
            <circle cx="{{ $point[0] }}" cy="{{ $point[1] }}" r="8" class="fill-amber-500"></circle>
        @endif
    </svg>
    <span class="absolute inset-x-s-4 bottom-s-4 flex items-center justify-between gap-s-3 rounded-sm bg-navy-950/85 px-s-4 py-s-3 text-sm">
        <span class="flex items-center gap-s-2"><x-icon name="map-pin" :size="18" class="text-amber-500" />{{ $label }}</span>
        <span class="inline-flex items-center gap-s-1 font-semibold group-hover/map:underline">{{ __('pages.contact.open_map') }}<x-icon name="external-link" :size="16" /></span>
    </span>
</a>
