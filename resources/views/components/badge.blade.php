{{--
    Small status label. variant: neutral | product | success | warning | danger | info.
    product uses the surrounding [data-product] colours, or pass product="sulfur".
--}}
@props(['variant' => 'neutral', 'product' => null, 'icon' => null])
@php
    $variants = [
        'neutral' => 'bg-surface-alt text-ink-muted ring-1 ring-inset ring-border',
        'product' => 'bg-product text-product-ink',
        'success' => 'bg-success/12 text-success-ink in-[.theme-dark]:text-success',
        'warning' => 'bg-amber-100 text-warning-ink in-[.theme-dark]:bg-amber-600/25 in-[.theme-dark]:text-amber-400',
        'danger' => 'bg-danger/10 text-danger',
        'info' => 'bg-teal-100 text-teal-700 in-[.theme-dark]:bg-teal-700/40 in-[.theme-dark]:text-teal-300',
    ];
@endphp
<span {{ $attributes->class('inline-flex h-6 items-center gap-s-1 rounded-xs px-s-2 text-2xs font-semibold leading-none whitespace-nowrap '.($variants[$variant] ?? $variants['neutral'])) }} @if ($product) data-product="{{ $product }}" @endif>
    @if ($icon)
        <x-icon :name="$icon" :size="14" />
    @endif
    {{ $slot }}
</span>
