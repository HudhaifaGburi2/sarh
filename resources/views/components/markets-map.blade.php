{{--
    Where we deliver: the region's countries (resources/data/maps/region.json, Natural Earth),
    our markets in a lighter navy, and teal routes that draw themselves from the loading port
    in southern Iraq (the amber sunrise dot) to each market. Server-rendered SVG, so it is its
    own static fallback. Each market is also a focusable pin with its name, and listed below.
    markets: Collection<Market> (active, with coordinates)
--}}
@props(['markets', 'title' => null, 'lead' => null, 'origin' => [30.03, 47.95]])
@php
    use App\Support\Countries;
    use App\Support\MapProjection;

    $map = MapProjection::load('region');
    $from = $map->project(...$origin);
    $rtl = \App\Support\Locales::dir(app()->getLocale()) === 'rtl';
    $iraq = Countries::numeric('IRQ');
    $highlight = $markets->map(fn ($market) => Countries::numeric($market->country_iso3))->filter()->all();

    $points = $markets
        ->filter(fn ($market) => $market->country_iso3 !== 'IRQ' && $market->latitude !== null && $market->longitude !== null)
        ->map(fn ($market) => ['name' => $market->localized('name'), 'xy' => $map->project($market->latitude, $market->longitude)])
        ->filter(fn (array $point) => $point['xy'] !== null)
        ->values();
    // Pins sit over the SVG by percentage from the inline start: mirrored on right-to-left pages.
    $place = fn (array $xy): array => [
        round(($rtl ? $map->width - $xy[0] : $xy[0]) / $map->width * 100, 2),
        round($xy[1] / $map->height * 100, 2),
    ];
@endphp
<x-section theme="deep" {{ $attributes->class('overflow-hidden') }} data-markets-map>
    <x-container size="wide" class="flex flex-col gap-s-8">
        @if (($title && ! $title->isEmpty()) || ($lead && ! $lead->isEmpty()))
            <div class="flex flex-col justify-between gap-s-4 md:flex-row md:items-end">
                @if ($title && ! $title->isEmpty())
                    <x-localized :text="$title" as="h2" data-reveal="fade-up" class="heading text-h2" />
                @endif
                @if ($lead && ! $lead->isEmpty())
                    <x-localized :text="$lead" as="p" data-reveal="fade-up" data-reveal-delay="60" class="max-w-[46ch] text-ink-muted" />
                @endif
            </div>
        @endif

        <figure class="flex flex-col gap-s-5">
            <div class="relative">
                <svg viewBox="0 0 {{ $map->width }} {{ $map->height }}" class="block h-auto w-full" role="img" aria-label="{{ __('pages.map.label', ['count' => $points->count()]) }}">
                    <g class="fill-navy-800 stroke-navy-950" stroke-width="0.75" stroke-linejoin="round">
                        @foreach ($map->paths() as $id => $path)
                            <path d="{{ $path }}" @class(['fill-navy-700' => in_array((string) $id, $highlight, true) && (string) $id !== $iraq, 'fill-navy-500' => (string) $id === $iraq])></path>
                        @endforeach
                    </g>
                    @if ($from)
                        <g class="map-routes stroke-teal-300" fill="none" stroke-width="1.5" stroke-linecap="round" data-reveal="draw">
                            @foreach ($points as $point)
                                <path d="{{ MapProjection::arc($from, $point['xy']) }}" pathLength="1" style="--i: {{ $loop->index }}"></path>
                            @endforeach
                        </g>
                        <g class="fill-teal-300">
                            @foreach ($points as $point)
                                <circle cx="{{ $point['xy'][0] }}" cy="{{ $point['xy'][1] }}" r="3.5"></circle>
                            @endforeach
                        </g>
                        <circle cx="{{ $from[0] }}" cy="{{ $from[1] }}" r="11" class="map-origin-ring fill-none stroke-amber-500" stroke-width="1.5"></circle>
                        <circle cx="{{ $from[0] }}" cy="{{ $from[1] }}" r="5.5" class="fill-amber-500"></circle>
                    @endif
                </svg>
                @foreach ($points as $point)
                    @php [$start, $top] = $place($point['xy']); @endphp
                    {{-- Centred on the point: 24px pin, pulled back half its size. A mouse-over hint
                         only: the same names are in the list below, so the pins are no extra
                         tab stops or small touch targets (WCAG 2.5.8). --}}
                    <span class="absolute -ms-3 -mt-3 flex" style="inset-inline-start: {{ $start }}%; top: {{ $top }}%" aria-hidden="true" data-map-pin>
                        <x-tooltip :text="$point['name']->text">
                            <span class="map-pin size-6 rounded-pill" data-name="{{ $point['name']->text }}"></span>
                        </x-tooltip>
                    </span>
                @endforeach
            </div>
            <figcaption class="flex flex-wrap items-center gap-x-s-6 gap-y-s-2 text-sm text-ink-muted">
                <span class="inline-flex items-center gap-s-2"><span class="size-2.5 rounded-pill bg-amber-500" aria-hidden="true"></span>{{ __('pages.map.origin') }}</span>
                <span class="inline-flex items-center gap-s-2"><span class="size-2.5 rounded-pill bg-teal-300" aria-hidden="true"></span>{{ __('pages.map.market') }}</span>
            </figcaption>
        </figure>

        <ul class="flex flex-wrap gap-s-2" aria-label="{{ __('pages.map.list') }}">
            @foreach ($markets as $market)
                <li><x-localized :text="$market->localized('name')" class="inline-flex min-h-9 items-center rounded-pill border border-navy-700 px-s-4 text-sm" /></li>
            @endforeach
        </ul>
    </x-container>
</x-section>
