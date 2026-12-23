{{-- The loads that suit the driver, and the trip they are on first. --}}
<template x-if="trip">
    <button type="button" x-on:click="show('trip')" data-current-trip
        class="flex w-full items-center gap-s-4 rounded-md bg-navy-900 p-s-5 text-start text-sand-50 active:bg-navy-800">
        <x-icon name="route" :size="32" class="shrink-0 text-amber-500" />
        <span class="min-w-0 flex-1">
            <span class="block text-sm text-navy-300">{{ __('driver.trip.title') }}</span>
            <span class="block text-lg font-semibold" x-text="trip.to.place"></span>
            <span class="block text-md" x-text="trip.status.label"></span>
        </span>
        <x-icon name="chevron-right" :size="24" class="shrink-0" />
    </button>
</template>

<h1 tabindex="-1" class="heading text-h3 outline-none">{{ __('driver.home.loads') }}</h1>

<div x-show="loads === null && online" class="flex justify-center py-s-6 text-teal-600" role="status">
    <x-icon name="loader-circle" :size="32" class="animate-spin motion-reduce:animate-none" :label="__('driver.loading')" />
</div>

<ul class="flex flex-col gap-s-4" x-show="loads?.length" data-loads>
    <template x-for="item in loads ?? []" x-bind:key="item.number">
        <li>
            <button type="button" x-on:click="openLoad(item.number)" x-bind:data-load="item.number"
                class="flex w-full flex-col gap-s-3 rounded-md border border-border bg-surface p-s-5 text-start active:bg-surface-alt"
                x-bind:class="item.place?.status === 'offered' && 'border-amber-500 border-2'">
                <span class="flex items-start justify-between gap-s-3">
                    <span class="text-lg font-semibold" x-text="item.product"></span>
                    @include('driver.partials.chip')
                </span>
                <span class="flex items-center gap-s-2 text-md"><x-icon name="map-pin" :size="20" class="shrink-0 text-teal-600" /><span x-text="item.to"></span></span>
                <span class="flex items-center gap-s-2 text-md"><x-icon name="calendar-days" :size="20" class="shrink-0 text-teal-600" /><span x-text="item.dates"></span></span>
                <span x-show="item.pay" class="flex items-center gap-s-2 text-md font-semibold"><x-icon name="banknote" :size="20" class="shrink-0 text-teal-600" /><span x-text="item.pay?.text"></span></span>
            </button>
        </li>
    </template>
</ul>

<div x-show="loads?.length === 0" class="flex flex-col items-center gap-s-3 rounded-md border border-dashed border-border px-s-5 py-s-8 text-center" data-no-loads>
    <x-icon name="truck" :size="44" class="text-teal-600" />
    <p class="text-md text-ink-muted">{{ __('driver.home.loads_empty') }}</p>
</div>
