{{--
    Responsive image: <picture> with AVIF and WebP sources, a JPEG srcset fallback, explicit
    width/height (no layout shift) and a blurred tiny placeholder underneath.
    image: a ResponsiveImage or a manifest name (php artisan sarh:images).
    alt is required; pass alt="" only for decorative images.
    priority: the page's LCP image (eager, fetchpriority=high, no fade).
    ratio: crop to an aspect ratio such as "4/5"; fit: cover | contain.
    position: object-position for the crop, such as a photo's focal point ("30% 70%").
--}}
@props(['image', 'alt', 'sizes' => '100vw', 'priority' => false, 'ratio' => null, 'fit' => 'cover', 'imgClass' => null, 'position' => null])
@php
    $image = $image instanceof \App\Support\Images\ResponsiveImage ? $image : \App\Support\Images\ResponsiveImage::fromManifest($image);
    $aspect = $ratio ? str_replace('/', ' / ', $ratio) : $image->ratio();
    $placeholderStyle = $image->placeholder ? "background-image:url('{$image->placeholder}')" : null;
@endphp
<span {{ $attributes->class('relative block overflow-hidden bg-surface-alt') }} style="aspect-ratio: {{ $aspect }}"
    @unless ($priority) x-data="lazyImage" @endunless>
    @if ($placeholderStyle)
        <span class="absolute inset-0 scale-110 bg-cover bg-center blur-xl" style="{{ $placeholderStyle }}" aria-hidden="true"></span>
    @endif
    <picture class="contents">
        @foreach ($image->sources as $type => $srcset)
            <source type="{{ $type }}" srcset="{{ $srcset }}" sizes="{{ $sizes }}">
        @endforeach
        <img
            src="{{ $image->src }}"
            @if ($image->srcset) srcset="{{ $image->srcset }}" sizes="{{ $sizes }}" @endif
            width="{{ $image->width }}"
            height="{{ $image->height }}"
            alt="{{ $alt }}"
            decoding="async"
            @if ($position) style="object-position: {{ $position }}" @endif
            @if ($priority) loading="eager" fetchpriority="high" @else loading="lazy" x-ref="img" x-on:load="loaded = true" x-bind:class="loaded ? 'opacity-100' : 'opacity-0'" @endif
            @class([
                'relative size-full transition-opacity duration-(--dur-4) ease-out',
                'object-cover' => $fit === 'cover',
                'object-contain' => $fit === 'contain',
                $imgClass,
            ])
        >
    </picture>
</span>
