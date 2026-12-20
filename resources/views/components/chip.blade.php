{{--
    Filter chip: a toggle button (aria-pressed). count shows the number of results;
    removable adds a clear icon and a label for screen readers.
--}}
@props(['pressed' => false, 'count' => null, 'removable' => false, 'icon' => null])
<button type="button" aria-pressed="{{ $pressed ? 'true' : 'false' }}" {{ $attributes->class([
    'inline-flex h-11 items-center gap-s-2 rounded-pill border-[1.5px] px-s-4 text-sm font-medium whitespace-nowrap',
    'transition-[background-color,border-color,color] duration-(--dur-2) ease-std active:scale-[.98] disabled:pointer-events-none disabled:opacity-50',
    'border-border bg-surface text-ink hover:border-navy-300' => ! $pressed,
    'border-navy-900 bg-navy-900 text-sand-50 in-[.theme-dark]:border-sand-50 in-[.theme-dark]:bg-sand-50 in-[.theme-dark]:text-navy-900' => $pressed,
]) }}>
    @if ($icon)
        <x-icon :name="$icon" :size="16" />
    @endif
    <span>{{ $slot }}</span>
    @if ($count !== null)
        <span @class(['text-xs', 'text-ink-muted' => ! $pressed, 'opacity-80' => $pressed])><x-ltr>{{ $count }}</x-ltr></span>
    @endif
    @if ($removable)
        <x-icon name="x" :size="16" />
        <span class="sr-only">{{ __('ui.remove_filter', ['label' => trim(strip_tags($slot))]) }}</span>
    @endif
</button>
