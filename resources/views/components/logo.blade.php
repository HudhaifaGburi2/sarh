{{--
    Brand lockups from sarh-alofuq-brand-kit/logos/svg. Never stretched, recoloured or redrawn.
    lockup: horizontal | stacked | mark · variant: color | reverse | mono-navy | mono-black | mono-white
    The horizontal lockup follows the page language unless $locale is given. Minimum width 160px.
--}}
@props(['lockup' => 'horizontal', 'variant' => 'color', 'locale' => null, 'width' => 176, 'alt' => null])
@php
    $loc = $locale ?? app()->getLocale();
    [$file, $vw, $vh] = match ($lockup) {
        'stacked' => ["stacked-{$variant}", 378, 355],
        'mark' => ["mark-{$variant}", 128, 120],
        default => ["horizontal-{$loc}-{$variant}", 489, 183],
    };
    $width = $lockup === 'mark' ? (int) $width : max((int) $width, 160);
    $height = (int) round($width * $vh / $vw);
@endphp
<img src="{{ Vite::asset("resources/images/logos/{$file}.svg") }}" width="{{ $width }}" height="{{ $height }}" alt="{{ $alt ?? config('sarh.short_name.'.$loc) }}" {{ $attributes->class('block select-none') }} draggable="false">
