{{-- Footer: base band on top, four columns, legal names in Arabic and English, CR slot, mark watermark at 4%. --}}
@php
    $locale = app()->getLocale();
    $categories = \App\Support\CatalogueMenu::categories();
    // Settings › Company and Settings › Sales (seeded from the SARH_* values).
    $site = app(\App\Settings\SiteSettings::class);
    $phone = $site->publicPhone();
    $email = app(\App\Settings\SalesSettings::class)->sales_email;
    $cr = $site->cr_number;
    $social = array_filter($site->social);
    $socialIcons = ['linkedin' => 'external-link', 'x' => 'x-brand', 'instagram' => 'instagram', 'facebook' => 'facebook'];
@endphp
<footer class="theme-dark relative overflow-hidden bg-navy-900 text-ink">
    <x-motif.base-band />
    <x-motif.mark class="pointer-events-none absolute -bottom-24 end-[-6rem] w-[36rem] text-sand-50 opacity-[.04]" />

    <x-container size="wide" class="relative grid grid-cols-2 gap-x-s-5 gap-y-s-7 py-s-8 tablet:grid-cols-3 lg:gap-s-7 lg:py-s-9 lg:grid-cols-[2fr_1fr_1fr_1.3fr]">
        <div class="col-span-full flex flex-col gap-s-4 lg:col-span-1">
            <x-logo variant="reverse" :width="184" />
            <p class="heading heading-sub text-xl">{{ config('sarh.tagline.'.$locale) }}</p>
            <p class="max-w-[34ch] text-sm text-ink-muted">{{ __('site.footer.about') }}</p>
        </div>

        <nav aria-labelledby="footer-products">
            <h2 id="footer-products" class="mb-s-3 text-sm font-semibold">{{ __('site.footer.products') }}</h2>
            <ul class="flex flex-col gap-s-1 text-sm text-ink-muted max-lg:gap-0 pointer-coarse:gap-0">
                @foreach ($categories as $category)
                    <li><a class="inline-flex items-center max-lg:min-h-11 max-lg:min-w-11 pointer-coarse:min-h-11 pointer-coarse:min-w-11 hover:text-teal-300" wire:navigate.hover href="{{ route('products.category', $category['slug']) }}">{{ \App\Support\CatalogueMenu::text($category['name']) }}</a></li>
                @endforeach
                <li><a class="inline-flex items-center max-lg:min-h-11 max-lg:min-w-11 pointer-coarse:min-h-11 pointer-coarse:min-w-11 hover:text-teal-300" wire:navigate.hover href="{{ route('products.index') }}">{{ __('site.nav.all_products') }}</a></li>
                <li><a class="inline-flex items-center max-lg:min-h-11 max-lg:min-w-11 pointer-coarse:min-h-11 pointer-coarse:min-w-11 hover:text-teal-300" href="{{ route('quote.create') }}">{{ __('site.cta.request_quotation') }}</a></li>
            </ul>
        </nav>

        <nav aria-labelledby="footer-company">
            <h2 id="footer-company" class="mb-s-3 text-sm font-semibold">{{ __('site.footer.company') }}</h2>
            <ul class="flex flex-col gap-s-1 text-sm text-ink-muted max-lg:gap-0 pointer-coarse:gap-0">
                @foreach (['about', 'quality', 'logistics', 'markets'] as $page)
                    <li><a class="inline-flex items-center max-lg:min-h-11 max-lg:min-w-11 pointer-coarse:min-h-11 pointer-coarse:min-w-11 hover:text-teal-300" wire:navigate.hover href="{{ route($page) }}">{{ __('site.nav.'.$page) }}</a></li>
                @endforeach
            </ul>
        </nav>

        <div class="max-tablet:col-span-full">
            <h2 class="mb-s-3 text-sm font-semibold">{{ __('site.footer.contact') }}</h2>
            <ul class="flex flex-col gap-s-2 text-sm text-ink-muted">
                <li class="flex items-start gap-s-2"><x-icon name="map-pin" :size="18" class="mt-1 text-teal-300" />{{ $site->address($locale) }}</li>
                @if ($phone)
                    <li class="flex items-start gap-s-2">
                        <x-icon name="phone" :size="18" class="mt-1 text-teal-300" />
                        <span class="sr-only">{{ __('site.footer.phone') }}:</span>
                        <a href="tel:{{ $phone }}" class="inline-flex items-center max-lg:min-h-11 max-lg:min-w-11 pointer-coarse:min-h-11 pointer-coarse:min-w-11 hover:text-teal-300"><x-ltr>{{ \App\Support\Phone::international($phone) }}</x-ltr></a>
                    </li>
                @endif
                <li class="flex items-start gap-s-2">
                    <x-icon name="mail" :size="18" class="mt-1 text-teal-300" />
                    <span class="sr-only">{{ __('site.footer.email') }}:</span>
                    @if ($email)
                        <a href="mailto:{{ $email }}" class="inline-flex items-center max-lg:min-h-11 max-lg:min-w-11 pointer-coarse:min-h-11 pointer-coarse:min-w-11 hover:text-teal-300"><x-ltr>{{ $email }}</x-ltr></a>
                    @else
                        {{-- PLACEHOLDER until the sales email is set in Settings › Sales --}}
                        <x-ltr>{{ 'sales@'.config('sarh.domain') }}</x-ltr>
                    @endif
                </li>
                <li class="flex items-start gap-s-2"><x-icon name="clock" :size="18" class="mt-1 text-teal-300" />{{ $site->hours($locale) }}</li>
            </ul>
            <x-button variant="whatsapp" size="sm" :href="\App\Support\WhatsApp::link()" class="mt-s-5" data-track="whatsapp_open">{{ __('site.cta.chat_sales') }}</x-button>
        </div>
    </x-container>

    <x-container size="wide" class="relative">
        <div class="flex flex-col gap-s-4 border-t border-navy-700 py-s-6 text-xs text-ink-muted lg:flex-row lg:items-end lg:justify-between">
            <div class="flex flex-col gap-s-1">
                <p>© <x-ltr>{{ now()->year }}</x-ltr> <bdi lang="ar">{{ config('sarh.legal_name.ar') }}</bdi></p>
                <p><bdi lang="en" dir="ltr">{{ config('sarh.legal_name.en') }}</bdi></p>
                <p>{{ __('site.footer.rights') }}</p>
                @if ($cr)
                    <p>{{ __('site.footer.cr') }}: <x-ltr>{{ $cr }}</x-ltr></p>
                @endif
            </div>
            <div class="flex flex-wrap items-center gap-s-5">
                <a class="inline-flex min-h-11 items-center hover:text-teal-300" wire:navigate.hover href="{{ route('legal.privacy') }}">{{ __('site.footer.privacy') }}</a>
                <a class="inline-flex min-h-11 items-center hover:text-teal-300" wire:navigate.hover href="{{ route('legal.terms') }}">{{ __('site.footer.terms') }}</a>
                @if ($social)
                    <ul class="flex items-center gap-s-1" aria-label="{{ __('site.footer.social') }}">
                        @foreach ($social as $network => $url)
                            <li>
                                <a href="{{ $url }}" rel="me noopener" target="_blank" class="inline-flex size-11 items-center justify-center rounded-sm hover:text-teal-300">
                                    <x-icon :name="$socialIcons[$network] ?? 'external-link'" :size="18" :label="ucfirst($network)" />
                                </a>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </div>
        </div>
    </x-container>
</footer>
