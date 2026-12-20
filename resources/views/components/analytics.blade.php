{{--
    Cookieless analytics (config sarh.analytics). Nothing is printed while the script URL is
    empty. Events come from resources/js/analytics.js: clicks on [data-track] and quote_submit.
--}}
@php
    $analytics = config('sarh.analytics');
    $nonce = Vite::cspNonce();
@endphp
@if (filled($analytics['script']) && filled($analytics['site_id']))
    @if ($analytics['provider'] === 'plausible')
        <script defer data-domain="{{ $analytics['site_id'] }}" src="{{ $analytics['script'] }}" @if ($nonce) nonce="{{ $nonce }}" @endif></script>
        {{-- Queue events sent before the script has loaded. --}}
        <script @if ($nonce) nonce="{{ $nonce }}" @endif>window.plausible = window.plausible || function () { (window.plausible.q = window.plausible.q || []).push(arguments); };</script>
    @else
        <script defer data-website-id="{{ $analytics['site_id'] }}" src="{{ $analytics['script'] }}" @if ($nonce) nonce="{{ $nonce }}" @endif></script>
    @endif
@endif
