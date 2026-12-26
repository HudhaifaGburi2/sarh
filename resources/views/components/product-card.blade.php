{{--
    A product on /products (ADR 0025): pictures to swipe, main specs, what to choose, and "Request quotation" at the bottom.
    A plain form that goes to /quote with the choices; resources/js/quote.js opens the quote sheet instead.
    category: ProductCategory from forCards(). Everything on it is edited in the admin (Categories).
--}}
@props(['category', 'priority' => false, 'sizes' => '(min-width: 1024px) 30vw, (min-width: 768px) 45vw, 92vw'])
@php
    $photos = $category->cardPhotos();
    $name = $category->localized('name');
    $grade = $category->cardGrade();
    $id = 'card-'.$category->id;
    $choices = $category->cardChoices()->take(8)->map(fn ($choice) => ['label' => $choice->name->keepUnits(), 'note' => $choice->note])->all();
    $packing = $category->packingTypes()->mapWithKeys(fn ($type) => [$type->key => ['label' => $type->localized('name')->keepUnits(), 'icon' => $type->icon ?: 'package']])->all();
@endphp
<article data-product="{{ $category->theme() }}" data-product-card="{{ $category->slug }}" aria-labelledby="{{ $id }}"
    {{ $attributes->class('group/card relative flex h-full flex-col overflow-hidden rounded-md border border-border bg-surface shadow-1') }}>
    <div class="relative isolate overflow-hidden bg-navy-900 text-sand-50">
        @if ($photos->isNotEmpty())
            <x-card-photos :photos="$photos" :name="$name->text" :quote="route('quote.create', ['category' => $category->id])" :priority="$priority" :sizes="$sizes">
                <span class="pointer-events-none absolute inset-0 bg-linear-to-t from-navy-950/90 via-navy-950/25 via-45% to-navy-950/0" aria-hidden="true"></span>
            </x-card-photos>
        @else
            <span class="relative block aspect-[4/3]"><x-motif.horizon-arcs :count="3" class="absolute inset-0 size-full text-product opacity-40" /></span>
        @endif
        <x-localized as="h2" :id="$id" :text="$name" class="heading heading-sub pointer-events-none absolute inset-x-0 bottom-0 p-s-5 text-h3 text-sand-50" />
        <span class="absolute bottom-0 start-0 h-1.5 w-16 bg-product" aria-hidden="true"></span>
    </div>

    <form method="get" action="{{ route('quote.create') }}" data-quote-card class="flex flex-1 flex-col gap-s-5 p-s-5">
        <input type="hidden" name="category" value="{{ $category->id }}">
        <x-localized as="p" :text="$category->localized('tagline')" class="text-sm text-ink-muted" />
        @if ($grade)
            <x-key-specs :specs="$grade->keySpecs()" class="border-y border-border" />
        @elseif (! $category->localized('description')->isEmpty())
            {{-- Where the specs will stand, so the choices of the cards line up. --}}
            <x-localized as="p" :text="$category->localized('description')" class="flex items-center border-y border-border py-s-4 text-sm lg:min-h-26" />
        @endif
        @unless ($category->localized('inspection')->isEmpty())
            <p class="flex items-start gap-s-2 text-sm font-semibold" data-inspection>
                <x-icon name="shield-check" :size="18" class="mt-0.5 shrink-0 text-accent-ink" />
                <x-localized :text="$category->localized('inspection')" />
            </p>
        @endunless
        @if ($choices)
            <x-choice-chips name="choice" :id="$id.'-choice'" :legend="__('catalogue.card.choose')" :options="$choices" />
        @endif
        @if ($packing)
            <x-choice-chips name="packing" :id="$id.'-packing'" :legend="__('catalogue.card.packing')" :options="$packing" />
        @endif
        <div class="mt-auto flex flex-col gap-s-2 pt-s-2">
            <x-button type="submit" size="lg" class="w-full" data-track="quote_open" data-track-from="card" data-track-grade="{{ $category->slug }}" data-card-quote>
                {{ __('catalogue.card.request_quote') }}<span class="sr-only">: {{ $name->text }}</span>
            </x-button>
            @if ($grade)
                <a href="{{ $category->products->count() === 1 ? $grade->setRelation('category', $category)->url() : $category->url() }}" wire:navigate.hover
                    class="link inline-flex min-h-11 items-center justify-center text-sm font-semibold">{{ __('catalogue.card.all_specs') }}<span class="sr-only">: {{ $name->text }}</span></a>
            @endif
        </div>
    </form>
</article>
