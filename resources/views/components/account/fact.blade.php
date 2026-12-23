{{-- One line of facts: a small label over its value. swatch: the classes of its colour in a chart. --}}
@props(['label', 'swatch' => null])
<div {{ $attributes->class('flex min-w-0 flex-col gap-0.5') }}>
    <dt class="flex items-center gap-s-2 text-xs text-ink-muted">@if ($swatch)<span class="size-3 shrink-0 rounded-xs {{ $swatch }}" aria-hidden="true"></span>@endif{{ $label }}</dt>
    <dd class="text-sm font-semibold wrap-anywhere">{{ $slot }}</dd>
</div>
