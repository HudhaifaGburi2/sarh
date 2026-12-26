{{--
    Site header. Over a hero (overlay) it is transparent with the reverse logo; after
    80px of scroll it turns solid navy-900 and compact. Products is a plain link to the
    catalogue, like the other links (the owner's choice: no mega-menu).
--}}
@props(['overlay' => false])
@php
    // 'active': the routes that mark the link as the current page.
    $links = [
        ['route' => 'products.index', 'label' => __('site.nav.products'), 'active' => 'products.*'],
        ['route' => 'quality', 'label' => __('site.nav.quality')],
        ['route' => 'logistics', 'label' => __('site.nav.logistics')],
        ['route' => 'markets', 'label' => __('site.nav.markets')],
        ['route' => 'about', 'label' => __('site.nav.about')],
        ['route' => 'contact', 'label' => __('site.nav.contact')],
    ];
    $locale = app()->getLocale();
    $clientPortal = \App\Http\Controllers\AccountController::isOpen();
@endphp
<header
    id="site-header"
    x-data="siteNav({ overlay: @js((bool) $overlay) })"
    x-on:scroll.window.passive="onScroll()"
    x-on:keydown.escape.window="menuOpen && closeMenu()"
    {{-- The quote sheet opening from the menu: step aside, or the menu's inert trap would lock it. --}}
    x-on:open-dialog.window="menuOpen = false"
    data-solid="{{ $overlay ? 'false' : 'true' }}"
    x-bind:data-solid="solid ? 'true' : 'false'"
    class="fixed inset-x-0 top-0 z-(--z-nav) border-b border-transparent text-ink-inverse transition-[background-color,border-color] duration-(--dur-3) ease-out data-[solid=true]:border-navy-700 data-[solid=true]:bg-navy-900"
>
    <x-container size="wide"
        data-compact="false"
        x-bind:data-compact="scrolled ? 'true' : 'false'"
        class="flex h-nav items-center gap-s-5 transition-[height] duration-(--dur-3) ease-out data-[compact=true]:h-nav-compact">

        <a wire:navigate.hover href="{{ route('home') }}" class="min-w-0 rounded-sm" aria-label="{{ config('sarh.short_name.'.$locale) }}, {{ __('site.home') }}">
            <x-logo variant="reverse" :width="168" alt="" />
        </a>

        <nav aria-label="{{ __('site.nav.label') }}" class="ms-s-4 hidden flex-1 items-center gap-s-1 lg:flex">
            @foreach ($links as $link)
                <a wire:navigate.hover href="{{ route($link['route']) }}" class="nav-link" @if (request()->routeIs($link['active'] ?? $link['route'])) aria-current="page" @endif>{{ $link['label'] }}</a>
            @endforeach
        </nav>

        <div class="ms-auto hidden items-center gap-s-3 lg:flex">
            <x-lang-switch />
            @if ($clientPortal)
                <a href="{{ route('account') }}" class="nav-link">{{ __('site.nav.client_login') }}</a>
            @endif
            <x-button :href="route('quote.create')" size="sm" data-track="quote_open">{{ __('site.cta.request_quotation') }}</x-button>
        </div>

        {{-- Every page opens in Arabic first: a foreign buyer finds the other language without the menu. --}}
        <x-lang-switch class="ms-auto lg:hidden" />
        <button type="button" x-ref="menuButton"
            class="-ms-s-3 -me-s-2 shrink-0 inline-flex size-11 items-center justify-center rounded-sm lg:hidden"
            aria-controls="mobile-menu" aria-expanded="false"
            x-bind:aria-expanded="menuOpen.toString()"
            x-on:click="openMenu()">
            <x-icon name="menu" :size="26" />
            <span class="sr-only">{{ __('site.nav.open_menu') }}</span>
        </button>
    </x-container>

    {{-- Mobile menu: full-screen navy sheet --}}
    <div id="mobile-menu" x-cloak
        x-show="menuOpen"
        x-trap.inert.noscroll="menuOpen"
        x-bind:data-open="menuOpen ? 'true' : 'false'"
        x-transition:enter="transition duration-(--dur-3) ease-out"
        x-transition:enter-start="opacity-0"
        x-transition:leave="transition duration-(--dur-2) ease-std"
        x-transition:leave-end="opacity-0"
        role="dialog" aria-modal="true" aria-label="{{ __('site.nav.label') }}"
        class="theme-dark fixed inset-0 z-(--z-sheet) flex flex-col bg-navy-900 text-ink short:overflow-y-auto lg:hidden">
        <x-container class="flex h-nav-compact shrink-0 items-center justify-between">
            <x-logo variant="reverse" :width="160" />
            <button type="button" class="inline-flex size-11 items-center justify-center rounded-sm" x-on:click="closeMenu()">
                <x-icon name="x" :size="26" />
                <span class="sr-only">{{ __('site.nav.close_menu') }}</span>
            </button>
        </x-container>

        <nav aria-label="{{ __('site.nav.label') }}" class="flex-1 overflow-y-auto short:flex-none short:overflow-visible">
            <x-container as="ul" class="flex flex-col gap-s-1 py-s-4 tablet:py-s-6 short:grid short:grid-cols-2 short:py-s-2">
                @foreach ($links as $link)
                    <li class="mobile-link" style="--i: {{ $loop->index }}">
                        <a wire:navigate.hover href="{{ route($link['route']) }}" class="mobile-link-text heading block py-s-2 text-h3 short:text-h4"
                            @if (request()->routeIs($link['active'] ?? $link['route'])) aria-current="page" @endif>{{ $link['label'] }}</a>
                    </li>
                @endforeach
            </x-container>
        </nav>

        <x-container class="flex shrink-0 flex-col gap-s-3 border-t border-navy-700 py-s-4 tablet:py-s-5 pb-[max(var(--s-5),env(safe-area-inset-bottom))]">
            <div class="flex items-center justify-between gap-s-3">
                <x-lang-switch />
                @if ($clientPortal)
                    <a href="{{ route('account') }}" class="inline-flex min-h-11 items-center text-sm text-link">{{ __('site.nav.client_login') }}</a>
                @endif
            </div>
            <div class="flex flex-col gap-s-3 tablet:flex-row">
            <x-button variant="whatsapp" size="lg" :href="\App\Support\WhatsApp::link()" class="w-full" data-track="whatsapp_open">{{ __('site.cta.chat_sales') }}</x-button>
            <x-button :href="route('quote.create')" size="lg" class="w-full" data-track="quote_open">{{ __('site.cta.request_quotation') }}</x-button>
            </div>
        </x-container>
    </div>
</header>
