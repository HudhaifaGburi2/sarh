{{-- Step 1 home: the hero and product divisions from the approved mock (templates/website.html).
     The cinematic sections (film, pinned showcase, stats, map) arrive in delivery step 6. --}}
@php
    $locale = app()->getLocale();
    $categories = \App\Support\CatalogueMenu::categories();
@endphp
<x-layouts.site :description="__('site.hero.lead')">
    <x-section theme="dark" padding="none" class="flex min-h-svh items-end overflow-hidden">
        <x-motif.landscape data-parallax="0.06" class="absolute bottom-0 end-0 h-auto w-[min(760px,92vw)] opacity-90 max-md:hidden" />
        <x-container size="wide" class="relative flex flex-col gap-s-5 pt-[calc(var(--nav-h)+var(--s-9))] pb-s-10">
            <x-eyebrow data-reveal="fade-up">{{ __('site.hero.eyebrow') }}</x-eyebrow>
            <x-heading :level="1" display data-reveal="words" data-reveal-delay="120" class="max-w-[13ch] leading-heading ltr:leading-tight">{{ __('site.hero.title') }}</x-heading>
            <p data-reveal="fade-up" data-reveal-delay="420" class="max-w-[46ch] text-lg text-ink-muted">{{ __('site.hero.lead') }}</p>
            <div data-reveal="fade-up" data-reveal-delay="560" class="mt-s-3 flex flex-wrap gap-s-3">
                <x-button :href="route('products.index')" size="lg" icon-end="arrow-right">{{ __('site.cta.explore_products') }}</x-button>
                <x-button :href="route('quote.create')" variant="ghost" size="lg" data-track="quote_open">{{ __('site.cta.request_quotation') }}</x-button>
            </div>
        </x-container>
    </x-section>

    <x-section>
        <x-container size="wide" class="flex flex-col gap-s-8">
            <div class="flex flex-col justify-between gap-s-4 md:flex-row md:items-end">
                <x-heading :level="2" data-reveal="lines">{{ __('site.hero.divisions_title') }}</x-heading>
                <p data-reveal="fade-up" data-reveal-delay="120" class="max-w-[42ch] text-ink-muted">{{ __('site.hero.divisions_lead') }}</p>
            </div>
            <x-grid :cols="3">
                @foreach ($categories as $category)
                    <a wire:navigate.hover href="{{ route('products.category', $category['slug']) }}" data-product="{{ $category['color'] }}" data-reveal="fade-up" data-reveal-delay="{{ $loop->index * 120 }}"
                        class="group/card relative flex min-h-[22rem] flex-col overflow-hidden rounded-md border border-border bg-surface">
                        <span class="relative block h-28 overflow-hidden bg-product">
                            <x-motif.horizon-arcs :count="3" class="absolute inset-0 size-full text-product-ink opacity-20 transition-transform duration-(--dur-4) ease-out group-hover/card:scale-105" />
                        </span>
                        <span class="flex flex-1 flex-col gap-s-2 p-s-6">
                            <span class="heading heading-sub text-h4">{{ \App\Support\CatalogueMenu::text($category['name']) }}</span>
                            @if ($locale === 'ar' && filled($category['name']['en'] ?? null))
                                <x-eyebrow>{{ strtoupper($category['name']['en']) }}</x-eyebrow>
                            @endif
                            <span class="text-ink-muted">{{ \App\Support\CatalogueMenu::text($category['tagline']) }}</span>
                            <span class="mt-auto inline-flex items-center gap-s-2 self-start border-b-2 border-accent pb-0.5 pt-s-4 font-semibold">
                                {{ __('site.nav.view_grades') }}
                                <x-icon name="arrow-right" :size="18" class="transition-transform duration-(--dur-3) ease-out group-hover/card:translate-x-1 rtl:group-hover/card:-translate-x-1" />
                            </span>
                        </span>
                    </a>
                @endforeach
            </x-grid>
        </x-container>
    </x-section>
</x-layouts.site>
