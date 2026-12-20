{{--
    variant: primary (amber) | secondary (navy) | ghost | link | whatsapp
    size: sm 44px | md 48px | lg 56px (44px is the smallest touch target). Renders <a> when href is set; internal links get
    wire:navigate unless navigate is false (never for /quote links, which open the quote sheet).
--}}
@props([
    'variant' => 'primary',
    'size' => 'md',
    'href' => null,
    'icon' => null,
    'iconEnd' => null,
    'loading' => false,
    'disabled' => false,
    'type' => 'button',
    'navigate' => null,
])
@php
    $base = 'group/btn inline-flex items-center justify-center gap-s-2 whitespace-nowrap font-semibold rounded-sm select-none '
        .'transition-[background-color,color,border-color,transform] duration-(--dur-2) ease-std active:scale-[.98] '
        .'aria-disabled:pointer-events-none aria-disabled:opacity-50 disabled:pointer-events-none disabled:opacity-50';
    $sizes = [
        'sm' => 'h-11 px-s-4 text-xs',
        'md' => 'h-12 px-s-5 text-sm',
        'lg' => 'h-14 px-s-6 text-md',
    ];
    $variants = [
        'primary' => 'bg-accent text-navy-900 hover:bg-accent-hover',
        'secondary' => 'bg-navy-900 text-sand-50 hover:bg-navy-800 in-[.theme-dark]:bg-sand-50 in-[.theme-dark]:text-navy-900 in-[.theme-dark]:hover:bg-white',
        'ghost' => 'border-[1.5px] border-current text-inherit hover:bg-ink/5 in-[.theme-dark]:hover:bg-sand-50/10',
        'link' => 'h-auto! min-h-11 px-0! rounded-none text-link underline decoration-1 underline-offset-[6px] hover:decoration-2',
        'whatsapp' => 'bg-navy-900 text-sand-50 hover:bg-navy-800 in-[.theme-dark]:bg-navy-800 in-[.theme-dark]:ring-1 in-[.theme-dark]:ring-navy-700 in-[.theme-dark]:hover:bg-navy-700',
    ];
    $iconSize = ['sm' => 16, 'md' => 18, 'lg' => 20][$size] ?? 18;
    $classes = $base.' '.($sizes[$size] ?? $sizes['md']).' '.($variants[$variant] ?? $variants['primary']);
    $startIcon = $variant === 'whatsapp' ? ($icon ?? 'whatsapp') : $icon;
    // Internal links use Livewire SPA navigation (page curtain); external ones load normally.
    // Links to /{locale}/quote open the quote sheet (resources/js/quote.js) instead of a page:
    // wire:navigate would take the page over on mouseup, before that click handler runs.
    $navigate ??= $href && str_starts_with($href, url('/')) && ! preg_match('#^/[a-z]{2}/quote/?$#', (string) parse_url($href, PHP_URL_PATH));
@endphp
@if ($href && ! $disabled)
    <a href="{{ $href }}" @if ($navigate) wire:navigate.hover @endif {{ $attributes->class($classes) }} @if($loading) aria-busy="true" @endif>
@elseif ($href)
    <a {{ $attributes->class($classes) }} aria-disabled="true" role="link">
@else
    <button type="{{ $type }}" {{ $attributes->class($classes) }} @disabled($disabled || $loading) @if($loading) aria-busy="true" @endif>
@endif
    @if ($loading)
        <x-icon name="loader-circle" :size="$iconSize" class="animate-spin motion-reduce:animate-none" />
    @elseif ($startIcon)
        <x-icon :name="$startIcon" :size="$iconSize" @class(['text-whatsapp' => $variant === 'whatsapp']) />
    @endif
    <span>{{ $slot }}</span>
    @if ($iconEnd)
        <x-icon :name="$iconEnd" :size="$iconSize" class="transition-transform duration-(--dur-3) ease-out group-hover/btn:translate-x-0.5 rtl:group-hover/btn:-translate-x-0.5" />
    @endif
@if ($href)
    </a>
@else
    </button>
@endif
