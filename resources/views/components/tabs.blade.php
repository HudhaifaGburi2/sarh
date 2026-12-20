{{--
    ARIA tabs. tabs: [key => label]; each panel is an <x-tabs.panel name="key">. Arrow keys
    follow the reading direction, Home/End jump. Without JavaScript the first panel shows.
--}}
@props(['tabs', 'active' => null, 'id' => null, 'label' => null])
@php
    $id ??= 'tabs-'.\Illuminate\Support\Str::random(6);
    $active ??= array_key_first($tabs);
@endphp
<div x-data="tabs(@js((string) $active))" {{ $attributes->class('flex flex-col gap-s-5') }}>
    <div role="tablist" @if ($label) aria-label="{{ $label }}" @endif x-on:keydown="onKeydown($event)"
        class="flex gap-s-1 overflow-x-auto border-b border-border [scrollbar-width:none]">
        @foreach ($tabs as $key => $tabLabel)
            <button type="button" role="tab" id="{{ $id }}-tab-{{ $key }}" data-key="{{ $key }}"
                aria-controls="{{ $id }}-panel-{{ $key }}"
                aria-selected="{{ (string) $key === (string) $active ? 'true' : 'false' }}"
                tabindex="{{ (string) $key === (string) $active ? '0' : '-1' }}"
                x-bind:aria-selected="active === @js((string) $key) ? 'true' : 'false'"
                x-bind:tabindex="active === @js((string) $key) ? 0 : -1"
                x-on:click="select(@js((string) $key))"
                class="relative -mb-px inline-flex min-h-11 items-center px-s-4 text-sm font-semibold whitespace-nowrap text-ink-muted transition-colors duration-(--dur-2) hover:text-ink aria-selected:text-ink after:absolute after:inset-x-s-2 after:bottom-0 after:h-0.5 after:scale-x-0 after:bg-accent after:transition-transform after:duration-(--dur-3) after:ease-out aria-selected:after:scale-x-100">
                {{ $tabLabel }}
            </button>
        @endforeach
    </div>
    {{ $slot }}
</div>
