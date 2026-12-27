{{--
    /products/{category}/{grade}: the gallery on the reading-start side and a sticky
    column with everything needed to ask for a quotation, then the full specification,
    the packing and loading photos, and other grades of the category.
--}}
@php
    $locale = app()->getLocale();
    $name = $product->localized('name');
    $summary = $product->localized('summary');
    $photos = $product->photos();
    $packingShots = $photos->filter(fn ($photo) => in_array($photo->shotType()?->value, ['packing', 'loading', 'storage'], true));
    $title = $product->localized('seo_title')->isEmpty() ? $name->text : $product->localized('seo_title')->text;
    $description = $product->localized('seo_description')->isEmpty() ? $summary->text : $product->localized('seo_description')->text;
    $untranslated = $locale !== \App\Support\Locales::SOURCE && ! $product->isTranslatedInto($locale);
    $locales = collect(\App\Support\Locales::codes())->filter(fn ($code) => $code === \App\Support\Locales::SOURCE || $product->isTranslatedInto($code))->values()->all();
    $quoteUrl = $product->quoteUrl($photos->first());
    $whatsapp = \App\Support\WhatsApp::link(__('catalogue.grade.whatsapp_message', ['name' => $name->text, 'url' => url()->current()]));
    $external = \App\Support\WhatsApp::isConfigured();
    $minOrder = $product->min_order_mt !== null ? rtrim(rtrim((string) $product->min_order_mt, '0'), '.') : null;
    $ports = $product->localized('loading_ports');
    $origin = $product->localized('origin');
    $specSheet = $product->getFirstMedia('spec_sheet');
    $msds = $product->getFirstMedia('msds');
@endphp
<x-layouts.site :title="$title" :description="$description" :overlay="false" :product="$category->theme()"
    :robots="$preview || $untranslated ? 'noindex, follow' : null" fab-class="max-lg:hidden" :bar="false" :own-bar="true"
    :locales="$locales" og-type="product" :image="$product->shareImage()?->getAvailableUrl(['og'])" :json-ld="[\App\Support\StructuredData::product($product)]">

    @if ($preview)
        <x-preview-banner :edit-url="\App\Filament\Resources\Products\ProductResource::getUrl('edit', ['record' => $product])" />
    @endif

    <x-section padding="tight" class="max-tablet:pt-s-4! pb-s-7! lg:pb-s-9!">
        <x-container size="wide" class="flex flex-col gap-s-6">
            <x-breadcrumbs :items="[
                ['label' => __('site.nav.products'), 'url' => route('products.index')],
                ['label' => $category->localized('name')->text, 'url' => $category->url()],
                ['label' => $name->text],
            ]" />

            @if ($untranslated)
                <p class="flex items-center gap-s-2 rounded-sm border border-border bg-surface px-s-4 py-s-3 text-sm text-ink-muted" data-translation-missing>
                    <x-icon name="info" :size="18" class="shrink-0" />
                    {{ __('catalogue.grade.translation_missing') }}
                </p>
            @endif

            <div class="grid grid-cols-1 gap-s-6 md:gap-s-8 lg:grid-cols-[minmax(0,1.15fr)_minmax(0,1fr)] lg:gap-s-9">
                <x-gallery :photos="$photos" :product="$product" class="lg:self-start" x-on:open-photo.window="open($event.detail)" />

                <div class="flex flex-col gap-s-6 lg:sticky lg:top-[calc(var(--nav-h-compact)+var(--s-5))] lg:self-start" data-grade-info>
                    <div class="flex flex-col gap-s-3">
                        <a href="{{ $category->url() }}" wire:navigate.hover class="inline-flex min-h-11 items-center self-start text-sm font-semibold text-link hover:underline">
                            <x-localized :text="$category->localized('name')" />
                        </a>
                        <x-localized :text="$name" as="h1" class="heading text-h2" />
                        @if ($product->marketNames()->isNotEmpty())
                            <div class="flex flex-col gap-s-2">
                                <p class="text-sm font-semibold">{{ __('catalogue.grade.names') }}</p>
                                <x-market-names :product="$product" />
                                <p class="text-xs text-ink-muted">{{ __('catalogue.grade.names_note') }}</p>
                            </div>
                        @elseif ($product->standard)
                            <p class="flex flex-wrap items-center gap-s-2 text-sm text-ink-muted">
                                {{ __('catalogue.grade.standard') }}
                                <x-tag ltr>{{ $product->standard }}</x-tag>
                            </p>
                        @endif
                        @unless ($summary->isEmpty())
                            <x-localized :text="$summary" as="p" class="text-md text-ink-muted" />
                        @endunless
                    </div>

                    <x-key-specs :specs="$product->keySpecs()" size="md" class="border-y border-border" aria-label="{{ __('catalogue.card.key_specs') }}" />

                    <dl class="grid grid-cols-2 gap-s-5 sm:grid-cols-3">
                        @unless ($origin->isEmpty())
                            <div class="flex flex-col gap-s-1">
                                <dt class="text-xs text-ink-muted">{{ __('catalogue.grade.origin') }}</dt>
                                <x-localized as="dd" :text="$origin" class="text-sm font-semibold" />
                            </div>
                        @endunless
                        @unless ($ports->isEmpty())
                            <div class="flex flex-col gap-s-1">
                                <dt class="text-xs text-ink-muted">{{ __('catalogue.grade.loading_ports') }}</dt>
                                <x-localized as="dd" :text="$ports" class="text-sm font-semibold" />
                            </div>
                        @endunless
                        @if ($minOrder)
                            <div class="flex flex-col gap-s-1">
                                <dt class="text-xs text-ink-muted">{{ __('catalogue.grade.min_order') }}</dt>
                                <dd class="text-sm font-semibold">{!! __('catalogue.grade.min_order_value', ['value' => '<bdi dir="ltr">'.e($minOrder).'</bdi>']) !!}</dd>
                            </div>
                        @endif
                    </dl>

                    @if ($product->packingTypes()->isNotEmpty())
                        <div class="flex flex-col gap-s-3">
                            <p class="text-xs font-semibold text-ink-muted">{{ __('catalogue.grade.packing') }}</p>
                            <x-packing-options :types="$product->packingTypes()" compact />
                        </div>
                    @endif

                    <div class="flex flex-col gap-s-3 sm:flex-row lg:flex-col xl:flex-row">
                        {{-- Grow only side by side: in a column, flex-1 would override the buttons' height. --}}
                        <x-button :href="$quoteUrl" size="lg" class="sm:flex-1 lg:flex-none xl:flex-1" data-track="quote_open" data-primary-quote>{{ __('catalogue.grade.request_quote') }}</x-button>
                        <x-button :href="$whatsapp" variant="whatsapp" size="lg" icon="whatsapp" class="sm:flex-1 lg:flex-none xl:flex-1" :navigate="false" data-track="whatsapp_open"
                            :target="$external ? '_blank' : null" :rel="$external ? 'noopener' : null">{{ __('catalogue.grade.whatsapp') }}</x-button>
                    </div>

                    @if ($specSheet || $msds)
                        <div class="flex flex-col gap-s-3">
                            <p class="text-xs font-semibold text-ink-muted">{{ __('catalogue.grade.downloads') }}</p>
                            @if ($specSheet)
                                <x-download-card :media="$specSheet" :label="__('catalogue.grade.spec_sheet')" />
                            @endif
                            @if ($msds)
                                <x-download-card :media="$msds" :label="__('catalogue.grade.msds')" />
                            @endif
                        </div>
                    @endif
                </div>
            </div>
        </x-container>
    </x-section>

    @php $descriptionHtml = trim((string) $product->localized('description')); @endphp
    @if ($product->specs->isNotEmpty() || $descriptionHtml !== '')
        <x-section theme="alt">
            <x-container size="wide" class="flex flex-col gap-s-8">
                @if ($descriptionHtml !== '')
                    <div class="rich-text text-md" @if ($product->localized('description')->isFallback) lang="ar" dir="rtl" @endif>
                        {!! \Illuminate\Support\Str::sanitizeHtml($descriptionHtml) !!}
                    </div>
                @endif
                <x-spec-table :product="$product" />
            </x-container>
        </x-section>
    @endif

    @if ($packingShots->isNotEmpty())
        <x-section>
            <x-container size="wide" class="flex flex-col gap-s-6">
                <x-heading :level="2">{{ __('catalogue.grade.packing_photos') }}</x-heading>
                <ul class="grid gap-s-5 sm:grid-cols-2 lg:grid-cols-3" data-packing-photos>
                    @foreach ($packingShots as $index => $photo)
                        @php $caption = $photo->localized('caption'); @endphp
                        <li>
                            <figure class="flex flex-col gap-s-2">
                                <button type="button" class="block cursor-zoom-in overflow-hidden rounded-md" x-data
                                    x-on:click="$dispatch('open-photo', {{ $index }})"
                                    aria-label="{{ __('catalogue.grade.open_photo', ['number' => $index + 1]) }}">
                                    <x-image :image="$photo->responsiveImage()" :alt="$photo->localized('alt')->text" ratio="4/3"
                                        sizes="(min-width: 1024px) 30vw, (min-width: 640px) 45vw, 92vw" :position="$photo->objectPosition()" />
                                </button>
                                @unless ($caption->isEmpty())
                                    <x-localized as="figcaption" :text="$caption" class="text-sm text-ink-muted" />
                                @endunless
                            </figure>
                        </li>
                    @endforeach
                </ul>
            </x-container>
        </x-section>
    @endif

    @if ($related->isNotEmpty())
        <x-section :theme="$packingShots->isNotEmpty() ? 'alt' : 'light'">
            <x-container size="wide" class="flex flex-col gap-s-6">
                <div class="flex flex-wrap items-end justify-between gap-s-4">
                    <x-heading :level="2">{{ __('catalogue.grade.related') }}</x-heading>
                    <x-button :href="$category->url()" variant="link" icon-end="arrow-right">{{ __('catalogue.card.view_grades') }}</x-button>
                </div>
                <ul class="grid gap-s-6 sm:grid-cols-2 xl:grid-cols-3" data-related>
                    @foreach ($related as $grade)
                        <li class="flex"><x-grade-card :product="$grade" class="w-full" /></li>
                    @endforeach
                </ul>
            </x-container>
        </x-section>
    @endif

    <x-cta-band :title="__('catalogue.category.cta_title')" :text="__('catalogue.category.cta_text')">
        <x-button :href="$quoteUrl" size="lg" data-track="quote_open">{{ __('catalogue.grade.request_quote') }}</x-button>
    </x-cta-band>

    {{-- Room for the sticky bar, so it never covers the end of the page. --}}
    <x-sticky-quote-bar :product="$product" :href="$quoteUrl" />
</x-layouts.site>
