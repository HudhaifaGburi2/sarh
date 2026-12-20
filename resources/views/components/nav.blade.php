{{--
    Site header. Over a hero (overlay) it is transparent with the reverse logo; after
    80px of scroll it turns solid navy-900 and compact. Products opens the mega-menu
    (hover intent 120ms or click; Esc closes; arrow keys move between tiles).
--}}
@props(['overlay' => false])
@php
    $links = [
        ['route' => 'quality', 'label' => __('site.nav.quality')],
        ['route' => 'logistics', 'label' => __('site.nav.logistics')],
        ['route' => 'markets', 'label' => __('site.nav.markets')],
        ['route' => 'about', 'label' => __('site.nav.about')],
        ['route' => 'contact', 'label' => __('site.nav.contact')],
    ];
    $categories = \App\Support\CatalogueMenu::categories();
    $locale = app()->getLocale();
    $productsActive = request()->routeIs('products.*');
    $clientPortal = config('sarh.features.client_portal');
@endphp
<header
    id="site-header"
    x-data="siteNav({ overlay: @js((bool) $overlay) })"
    x-on:scroll.window.passive="onScroll()"
    x-on:keydown.escape.window="megaOpen ? closeMega() : (menuOpen && closeMenu())"
    {{-- The quote sheet opening from the menu: step aside, or the menu's inert trap would lock it. --}}
    x-on:open-dialog.window="menuOpen = false; megaOpen && closeMega(false)"
    data-solid="{{ $overlay ? 'false' : 'true' }}"
    x-bind:data-solid="solid ? 'true' : 'false'"
    class="fixed inset-x-0 top-0 z-(--z-nav) border-b border-transparent text-ink-inverse transition-[background-color,border-color] duration-(--dur-3) ease-out data-[solid=true]:border-navy-700 data-[solid=true]:bg-navy-900"
>
    <x-container size="wide"
        data-compact="false"
        x-bind:data-compact="scrolled ? 'true' : 'false'"
        class="flex h-nav items-center gap-s-5 transition-[height] duration-(--dur-3) ease-out data-[compact=true]:h-nav-compact">

        <a wire:navigate.hover href="{{ route('home') }}" class="shrink-0 rounded-sm" aria-label="{{ config('sarh.short_name.'.$locale) }}, {{ __('site.home') }}">
            <x-logo variant="reverse" :width="168" alt="" />
        </a>

        <nav aria-label="{{ __('site.nav.label') }}" class="ms-s-4 hidden flex-1 items-center gap-s-1 lg:flex">
            <button type="button"
                x-ref="megaButton"
                class="nav-link"
                aria-controls="mega-products"
                aria-expanded="false"
                x-bind:aria-expanded="megaOpen.toString()"
                @if ($productsActive) aria-current="page" @endif
                x-on:mouseenter="hoverMega(true)"
                x-on:mouseleave="hoverMega(false)"
                x-on:click="toggleMega()">
                {{ __('site.nav.products') }}
                <x-icon name="chevron-down" :size="16" class="transition-transform duration-(--dur-3) ease-out" x-bind:class="megaOpen && 'rotate-180'" />
            </button>
            @foreach ($links as $link)
                <a wire:navigate.hover href="{{ route($link['route']) }}" class="nav-link" @if (request()->routeIs($link['route'])) aria-current="page" @endif>{{ $link['label'] }}</a>
            @endforeach
        </nav>

        <div class="ms-auto hidden items-center gap-s-3 lg:flex">
            <x-lang-switch />
            @if ($clientPortal)
                <a href="#" class="nav-link">{{ __('site.nav.client_login') }}</a>
            @endif
            <x-button :href="route('quote.create')" size="sm" data-track="quote_open">{{ __('site.cta.request_quotation') }}</x-button>
        </div>

        <button type="button" x-ref="menuButton"
            class="ms-auto inline-flex size-11 items-center justify-center rounded-sm lg:hidden"
            aria-controls="mobile-menu" aria-expanded="false"
            x-bind:aria-expanded="menuOpen.toString()"
            x-on:click="openMenu()">
            <x-icon name="menu" :size="26" />
            <span class="sr-only">{{ __('site.nav.open_menu') }}</span>
        </button>
    </x-container>

    {{-- Products mega-menu --}}
    <div id="mega-products" x-ref="mega" x-cloak
        x-show="megaOpen"
        x-trap="megaTrap"
        x-on:mouseenter="hoverMega(true)"
        x-on:mouseleave="hoverMega(false)"
        x-on:keydown="moveFocus($event)"
        x-on:click.outside="megaTrap && closeMega(false)"
        x-transition:enter="transition duration-(--dur-3) ease-out"
        x-transition:enter-start="opacity-0 -translate-y-2"
        x-transition:leave="transition duration-(--dur-2) ease-std"
        x-transition:leave-end="opacity-0"
        class="theme-dark absolute inset-x-0 top-full hidden border-b border-navy-700 bg-navy-950 lg:block">
        <x-container size="wide" class="grid grid-cols-[repeat(var(--tiles),minmax(0,1fr))_14rem]" style="--tiles: {{ max(1, min(4, count($categories))) }} gap-s-5 py-s-7">
            @foreach ($categories as $category)
                <a wire:navigate.hover href="{{ route('products.category', $category['slug']) }}" data-mega-item data-product="{{ $category['color'] }}"
                    class="group/tile flex flex-col overflow-hidden rounded-md bg-navy-900 ring-1 ring-navy-700 transition-[box-shadow] duration-(--dur-3) hover:ring-navy-500">
                    <span class="relative block aspect-[16/7] overflow-hidden bg-product">
                        <x-motif.horizon-arcs :count="2" class="absolute inset-0 size-full text-product-ink opacity-25 transition-transform duration-(--dur-4) ease-out group-hover/tile:scale-105" />
                    </span>
                    <span class="flex flex-1 flex-col gap-s-2 border-t-4 border-product p-s-5">
                        <span class="heading heading-sub text-xl">{{ \App\Support\CatalogueMenu::text($category['name']) }}</span>
                        <span class="text-xs text-ink-muted">{{ \App\Support\CatalogueMenu::text($category['tagline']) }}</span>
                        <span class="mt-auto flex flex-wrap gap-s-2 pt-s-3" aria-label="{{ __('site.nav.top_grades') }}">
                            @foreach ($category['grades'] as $grade)
                                <span dir="ltr" class="ltr rounded-xs border border-navy-700 px-s-2 text-2xs text-ink-muted">{{ $grade }}</span>
                            @endforeach
                        </span>
                    </span>
                </a>
            @endforeach
            <div class="flex flex-col justify-end gap-s-4 border-s border-navy-700 ps-s-5">
                <x-motif.horizon-rule dot="start" tone="inverse" class="opacity-60" />
                <a wire:navigate.hover href="{{ route('products.index') }}" data-mega-item class="inline-flex items-center gap-s-2 font-semibold text-link hover:underline">
                    {{ __('site.nav.all_products') }}
                    <x-icon name="arrow-right" :size="18" />
                </a>
            </div>
        </x-container>
    </div>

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
        class="theme-dark fixed inset-0 z-(--z-sheet) flex flex-col bg-navy-900 text-ink lg:hidden">
        <x-container class="flex h-nav-compact shrink-0 items-center justify-between">
            <x-logo variant="reverse" :width="160" />
            <button type="button" class="inline-flex size-11 items-center justify-center rounded-sm" x-on:click="closeMenu()">
                <x-icon name="x" :size="26" />
                <span class="sr-only">{{ __('site.nav.close_menu') }}</span>
            </button>
        </x-container>

        <nav aria-label="{{ __('site.nav.label') }}" class="flex-1 overflow-y-auto">
            <x-container as="ul" class="flex flex-col gap-s-1 py-s-6">
                @foreach (array_merge([['route' => 'products.index', 'label' => __('site.nav.products')]], $links) as $link)
                    <li class="mobile-link" style="--i: {{ $loop->index }}">
                        <a wire:navigate.hover href="{{ route($link['route']) }}" class="heading block py-s-2 text-h3"
                            @if (request()->routeIs($link['route'])) aria-current="page" @endif>{{ $link['label'] }}</a>
                    </li>
                @endforeach
            </x-container>
        </nav>

        <x-container class="flex shrink-0 flex-col gap-s-3 border-t border-navy-700 py-s-5 pb-[max(var(--s-5),env(safe-area-inset-bottom))]">
            <div class="flex items-center justify-between gap-s-3">
                <x-lang-switch />
                @if ($clientPortal)
                    <a href="#" class="text-sm text-link">{{ __('site.nav.client_login') }}</a>
                @endif
            </div>
            <x-button variant="whatsapp" size="lg" :href="\App\Support\WhatsApp::link()" class="w-full" data-track="whatsapp_open">{{ __('site.cta.chat_sales') }}</x-button>
            <x-button :href="route('quote.create')" size="lg" class="w-full" data-track="quote_open">{{ __('site.cta.request_quotation') }}</x-button>
        </x-container>
    </div>
</header>
