{{-- Transport › Truck map (App\Filament\Pages\TruckMap). Styles in resources/css/truck-map.css. --}}
<x-filament-panels::page>
    @php($trucks = $this->trucks())

    <div class="truck-map" wire:poll.60s="look">
        <div wire:ignore class="truck-map__view" id="truck-map" role="region" aria-label="{{ __('shipments.map.title') }}"
            data-tiles="{{ config('sarh.map_tiles') }}" data-trucks="{{ $trucks->toJson(JSON_UNESCAPED_UNICODE) }}"
            data-factories="{{ $this->factories()->toJson(JSON_UNESCAPED_UNICODE) }}"
            data-texts="{{ json_encode(['open' => __('shipments.map.open'), 'factory' => __('shipments.map.factory'), 'in' => __('shipments.map.zoom_in'), 'out' => __('shipments.map.zoom_out')], JSON_UNESCAPED_UNICODE) }}"></div>

        <x-filament::section :heading="__('shipments.map.live').' ('.$trucks->count().')'" compact class="truck-map__list">
            @forelse ($trucks as $truck)
                <div wire:key="{{ $truck['id'] }}" data-truck="{{ $truck['id'] }}" @if ($truck['late']) data-late @endif class="truck-map__row">
                    <div>
                        <a href="{{ $truck['url'] }}" class="truck-map__name">{{ $truck['driver'] ?: $truck['id'] }}</a>
                        @if ($truck['late'])<x-filament::badge color="danger" size="sm">{{ __('shipments.map.late') }}</x-filament::badge>@endif
                    </div>
                    <span>{{ $truck['status'] }} · {{ $truck['to'] }}</span>
                    @if ($truck['late'])<span class="truck-map__late">{{ $truck['late'] }}</span>@endif
                    <span class="truck-map__seen">{{ $truck['seen'] }}
                        @if ($truck['at'])<button type="button" data-show="{{ $truck['id'] }}" class="truck-map__show">{{ __('shipments.map.show') }}</button>@endif</span>
                </div>
            @empty
                <p>{{ __('shipments.map.none') }}</p>
            @endforelse
        </x-filament::section>
    </div>

    @vite('resources/js/truck-map.js')
</x-filament-panels::page>
