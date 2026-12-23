{{-- The driver app's button: full width, 56px, one main action per screen. --}}
@props(['variant' => 'primary', 'type' => 'button'])
@php
    $variants = [
        'primary' => 'bg-accent text-navy-900 active:bg-accent-hover',
        'secondary' => 'bg-navy-900 text-sand-50 active:bg-navy-800',
        'ghost' => 'border-[1.5px] border-border bg-surface text-ink active:bg-surface-alt',
    ];
@endphp
<button type="{{ $type }}" x-bind:disabled="busy" {{ $attributes->class('flex min-h-14 w-full items-center justify-center gap-s-2 rounded-sm px-s-5 text-md font-semibold disabled:opacity-60 '.$variants[$variant]) }}>{{ $slot }}</button>
