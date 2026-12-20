{{--
    Short hint on hover and keyboard focus (role=tooltip, aria-describedby). The trigger
    is the slot; keep the text to one line. placement: top | bottom.
--}}
@props(['text', 'placement' => 'top'])
@php $tipId = 'tip-'.\Illuminate\Support\Str::random(6); @endphp
<span x-data="tooltip" class="relative inline-flex"
    x-on:mouseenter="show()" x-on:mouseleave="hide()"
    x-on:focusin="show(0)" x-on:focusout="hide()" x-on:keydown.escape="hide()"
    {{ $attributes }}>
    <span aria-describedby="{{ $tipId }}" class="inline-flex">{{ $slot }}</span>
    <span id="{{ $tipId }}" role="tooltip" x-cloak x-show="shown"
        x-transition:enter="transition duration-(--dur-2) ease-out" x-transition:enter-start="opacity-0 translate-y-1"
        x-transition:leave="transition duration-(--dur-1)" x-transition:leave-end="opacity-0"
        @class([
            'pointer-events-none absolute start-1/2 z-(--z-toast) w-max max-w-64 -translate-x-1/2 rtl:translate-x-1/2 rounded-sm bg-navy-950 px-s-3 py-s-2 text-xs leading-normal text-sand-50 shadow-2',
            'bottom-full mb-s-2' => $placement === 'top',
            'top-full mt-s-2' => $placement === 'bottom',
        ])>{{ $text }}</span>
</span>
