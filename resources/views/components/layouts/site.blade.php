{{--
    Public site layout. lang/dir come from the URL locale (/ar RTL default, /en LTR).
    overlay: the page starts with a dark full-bleed section, so the nav begins transparent.
    fab: show the floating WhatsApp button; fabClass: classes for it (max-lg:hidden where a sticky bar takes its place).
    bar: phones and tablets get the thumb bar (products, WhatsApp, quotation) instead of the floating button. Off where the page
    has a quotation button of its own at hand: a grade (ownBar: it brings its own), the product cards, the request form.
    image: absolute URL of the share picture (the og rendition); without one, the branded default.
    ogType: website | product. jsonLd: schema.org objects for this page (App\Support\StructuredData);
    the company's Organization is on every page. locales: the languages this page really exists in
    (hreflang), when not all of them (a grade not yet translated).
--}}
@props(['title' => null, 'description' => null, 'overlay' => true, 'product' => null, 'robots' => null, 'fab' => true, 'fabClass' => null, 'bar' => true, 'ownBar' => false,
    'image' => null, 'ogType' => 'website', 'jsonLd' => [], 'locales' => null])
@php
    $locale = app()->getLocale();
    $dir = LaravelLocalization::getCurrentLocaleDirection();
    $siteName = config('sarh.short_name.'.$locale);
    $fullTitle = $title ? "{$title} | {$siteName}" : "{$siteName} | ".config('sarh.tagline.'.$locale);
    // Two preloads per locale: Arabic pages need Plex Arabic 400 + Kufi 800, English pages Plex Latin 400 + 600.
    $preload = $locale === 'ar'
        ? ['ibm-plex-sans-arabic-arabic-400-normal', 'noto-kufi-arabic-arabic-800-normal']
        : ['ibm-plex-sans-arabic-latin-400-normal', 'ibm-plex-sans-arabic-latin-600-normal'];
@endphp
<!DOCTYPE html>
<html lang="{{ $locale }}" dir="{{ $dir }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <title>{{ $fullTitle }}</title>
    {{-- Which build this page has: x-fresh-page. --}}
    <meta name="build" content="{{ Vite::manifestHash() }}">
    @if ($description)
        <meta name="description" content="{{ $description }}">
    @endif
    @if (! config('sarh.indexable'))
        <meta name="robots" content="noindex, nofollow">
    @elseif ($robots)
        <meta name="robots" content="{{ $robots }}">
    @endif
    <link rel="canonical" href="{{ url()->current() }}">
    @php($alternates = $locales ?? LaravelLocalization::getSupportedLanguagesKeys())
    @if (count($alternates) > 1)
        @foreach ($alternates as $code)
            <link rel="alternate" hreflang="{{ $code }}" href="{{ LaravelLocalization::getLocalizedURL($code, request()->url(), [], true) }}">
        @endforeach
        <link rel="alternate" hreflang="x-default" href="{{ LaravelLocalization::getLocalizedURL(\App\Support\Locales::SOURCE, request()->url(), [], true) }}">
    @endif
    <meta name="theme-color" content="{{ \App\Support\BrandTokens::get('navy-900') }}">
    <link rel="icon" href="{{ asset('favicon.ico') }}" sizes="48x48">
    <link rel="icon" href="{{ asset('favicon.svg') }}" type="image/svg+xml">
    <link rel="apple-touch-icon" href="{{ asset('apple-touch-icon.png') }}">
    @foreach ($preload as $font)
        <link rel="preload" as="font" type="font/woff2" crossorigin href="{{ Vite::asset("resources/fonts/{$font}.woff2") }}">
    @endforeach
    {{-- Motion is opt-in: html.motion hides reveal targets until motion.js shows them. Skipped
         under prefers-reduced-motion, and removed again if the bundle has not started in 3s. --}}
    <script @if (Vite::cspNonce()) nonce="{{ Vite::cspNonce() }}" @endif>
        if (!matchMedia('(prefers-reduced-motion: reduce)').matches) {
            document.documentElement.classList.add('motion');
            setTimeout(function () { if (!window.__motionReady) document.documentElement.classList.remove('motion'); }, 3000);
        }
    </script>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @livewireStyles
    <x-analytics />
    <x-social-meta :title="$title ?? $siteName" :description="$description" :type="$ogType"
        :image="$image ?: asset('images/og/default-'.$locale.'.png')" />
    <x-json-ld :data="[\App\Support\StructuredData::organization($locale), ...$jsonLd]" />
    {{ $head ?? '' }}
</head>
<body {{ $attributes->class('min-h-svh bg-bg text-ink antialiased') }} @if ($product) data-product="{{ $product }}" @endif>
    <a href="#main" class="skip-link">{{ __('site.skip_to_content') }}</a>
    @include('partials.icon-sprite')

    <x-nav :overlay="$overlay" />

    <main id="main" tabindex="-1" @class(['outline-none', 'pt-nav' => ! $overlay])>
        {{ $slot }}
    </main>

    <x-footer />

    @if ($fab && $bar)
        <x-thumb-bar :waits="request()->routeIs('home')" />
    @elseif ($ownBar)
        {{-- Room for the page's own bar (x-sticky-quote-bar), under the footer. --}}
        <div class="box-content h-18 bg-navy-900 pb-[env(safe-area-inset-bottom)] lg:hidden" aria-hidden="true"></div>
    @endif

    @if ($fab)
        {{-- In a landmark of its own, so screen-reader users find it by region too. --}}
        <aside aria-label="{{ __('site.cta.chat_sales') }}">
            <x-whatsapp-fab :class="$bar ? 'max-lg:hidden' : $fabClass" />
        </aside>
    @endif

    {{-- The quote sheet. "Request quotation" links open it (resources/js/quote.js); the form
         loads the first time it opens. /quote shows the form in the page instead. --}}
    @unless (request()->routeIs('quote.create'))
        <x-drawer name="quote" id="quote-sheet" :title="__('quote.sheet.title')" :snap="true">
            <livewire:quote-form :sheet="true" lazy />
        </x-drawer>
    @endunless
    <x-toast />

    @livewireScriptConfig
</body>
</html>
