{{-- Hairline with the amber sunrise dot. dot: center | start | end (logical, follows reading direction). --}}
@props(['dot' => 'center', 'tone' => 'ink'])
@php
    $position = ['center' => 'start-1/2 -ms-[5px]', 'start' => 'start-s-6', 'end' => 'end-s-6'][$dot] ?? 'start-1/2 -ms-[5px]';
    $line = ['ink' => 'bg-ink', 'muted' => 'bg-border', 'inverse' => 'bg-sand-50'][$tone] ?? 'bg-ink';
@endphp
<div {{ $attributes->class('relative h-[10px] w-full') }} aria-hidden="true">
    <span class="absolute inset-x-0 top-1/2 h-[1.5px] -translate-y-1/2 {{ $line }}"></span>
    <span class="absolute top-0 size-[10px] rounded-pill bg-amber-500 {{ $position }}"></span>
</div>
