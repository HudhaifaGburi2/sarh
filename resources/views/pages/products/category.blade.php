{{--
    /products/{category}: a band in the product colour with the macro photo, the
    introduction, the filterable grade grid, common questions and a closing call to action.
--}}
@php
    $name = $category->localized('name');
    $tagline = $category->localized('tagline');
    $hero = $category->getFirstMedia('hero');
    $title = $category->localized('seo_title')->isEmpty() ? $name->text : $category->localized('seo_title')->text;
    $description = $category->localized('seo_description')->isEmpty() ? $tagline->text : $category->localized('seo_description')->text;
    $whatsapp = \App\Support\WhatsApp::link(__('catalogue.grade.whatsapp_message', ['name' => $name->text, 'url' => url()->current()]));
@endphp
<x-layouts.site :title="$title" :description="$description" :overlay="false" :product="$category->theme()"
    :robots="$preview ? 'noindex, nofollow' : null">
    <x-slot:head>
        <x-social-meta :title="$title" :description="$description" :image="$category->shareImage()?->getAvailableUrl(['og'])" />
    </x-slot:head>

    @if ($preview)
        <x-preview-banner :edit-url="\App\Filament\Resources\ProductCategories\ProductCategoryResource::getUrl('edit', ['record' => $category])" />
    @endif

    <x-section padding="none" class="overflow-hidden bg-product text-product-ink" data-category-hero>
        <x-container size="wide" class="relative grid gap-s-7 py-s-8 lg:min-h-[28rem] lg:grid-cols-2 lg:items-end lg:py-s-10">
            <div class="flex flex-col gap-s-5">
                <x-breadcrumbs :items="[['label' => __('site.nav.products'), 'url' => route('products.index')], ['label' => $name->text]]" class="[--link:currentColor] opacity-80" />
                <x-localized :text="$name" as="h1" class="heading text-h1 max-w-[16ch]" />
                <x-localized :text="$tagline" as="p" class="max-w-[46ch] text-lg opacity-90" />
            </div>
            @if ($hero)
                <div class="relative lg:absolute lg:inset-y-0 lg:end-0 lg:w-[46%]">
                    <x-image :image="$hero->responsiveImage()" :alt="$hero->localized('alt')->text" sizes="(min-width: 1024px) 46vw, 100vw"
                        ratio="16/10" priority :position="$hero->objectPosition()" class="rounded-md lg:aspect-auto! lg:h-full lg:rounded-none" />
                </div>
            @endif
        </x-container>
    </x-section>

    <x-section>
        <x-container size="wide" class="flex flex-col gap-s-8">
            @unless ($category->localized('description')->isEmpty())
                <x-localized :text="$category->localized('description')" as="p" class="max-w-text text-lg text-ink-muted" />
            @endunless

            <div class="flex flex-col gap-s-6">
                <x-heading :level="2">{{ __('catalogue.category.grades_title') }}</x-heading>
                <livewire:category-grades :category="$category" :include-drafts="$preview || auth()->user()?->can('viewAny', \App\Models\Product::class)" />
            </div>
        </x-container>
    </x-section>

    <x-section theme="alt">
        <x-container size="text" class="flex flex-col gap-s-6">
            <x-heading :level="2">{{ __('catalogue.category.faq_title') }}</x-heading>
            <x-accordion name="category-faq">
                @foreach (__('catalogue.faq') as $item)
                    <x-accordion.item :title="$item['q']">
                        <p class="text-ink-muted">{{ $item['a'] }}</p>
                    </x-accordion.item>
                @endforeach
            </x-accordion>
        </x-container>
    </x-section>

    <x-cta-band :title="__('catalogue.category.cta_title')" :text="__('catalogue.category.cta_text')">
        <x-button :href="route('quote.create')" size="lg" data-track="quote_open">{{ __('catalogue.grade.request_quote') }}</x-button>
        <x-button :href="$whatsapp" variant="whatsapp" size="lg" icon="whatsapp" :navigate="false" data-track="whatsapp_open"
            :target="\App\Support\WhatsApp::isConfigured() ? '_blank' : null" :rel="\App\Support\WhatsApp::isConfigured() ? 'noopener' : null">{{ __('catalogue.grade.whatsapp') }}</x-button>
    </x-cta-band>
</x-layouts.site>
