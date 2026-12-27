{{--
    Grade card: photo (4:3), the grade code large and left to right, the standard, the
    key specs as a mini table, packing icons, and two actions: Details and a compact
    Request quotation. Hover lifts it 2px. product: Product loaded with forCards().
--}}
@props(['product', 'headingLevel' => 3, 'sizes' => '(min-width: 1280px) 26vw, (min-width: 768px) 45vw, 92vw'])
@php
    $image = $product->cardImage();
    $name = $product->localized('name');
    $packing = $product->packingTypes();
    $url = $product->url();
@endphp
<article data-product="{{ $product->category->theme() }}" data-grade-card
    {{ $attributes->class('group/card relative flex flex-col overflow-hidden rounded-md border border-border bg-surface transition-[translate,box-shadow] duration-(--dur-3) ease-out hover:-translate-y-0.5 hover:shadow-1') }}>
    {{-- The title link below is stretched over the whole card, photo included. --}}
    <div class="relative overflow-hidden bg-product">
        @if ($image)
            <x-image :image="$image->responsiveImage()" alt="" :sizes="$sizes" ratio="4/3" :position="$image->objectPosition()" />
        @else
            <span class="block aspect-[4/3]"><x-motif.horizon-arcs :count="3" class="size-full text-product-ink opacity-25" /></span>
        @endif
        <span class="absolute bottom-0 start-0 h-1 w-12 bg-product transition-[width] duration-(--dur-4) ease-out group-hover/card:w-full"></span>
    </div>

    <div class="flex flex-1 flex-col gap-s-4 p-s-5">
        <div class="flex flex-col gap-s-1">
            @if ($product->marketNames()->isEmpty() && $product->standard)
                <p class="text-xs font-medium tracking-wide text-ink-muted"><bdi dir="ltr">{{ $product->standard }}</bdi></p>
            @endif
            <h{{ $headingLevel }} class="flex flex-col items-start gap-s-1">
                @if ($product->grade_code)
                    <bdi dir="ltr" class="text-h3 leading-tight font-semibold">{{ $product->grade_code }}</bdi>
                @endif
                <a href="{{ $url }}" wire:navigate.hover class="text-md font-semibold text-ink pointer-coarse:-my-s-1 pointer-coarse:inline-flex pointer-coarse:min-h-11 pointer-coarse:min-w-11 pointer-coarse:items-center after:absolute after:inset-0 after:content-[''] hover:underline">
                    <x-localized :text="$name" />
                </a>
            </h{{ $headingLevel }}>
        </div>

        <x-market-names :product="$product" />

        <x-key-specs :specs="$product->keySpecs()" aria-label="{{ __('catalogue.card.key_specs') }}" />

        <div class="mt-auto flex items-center justify-between gap-s-3 pt-s-2">
            @if ($packing->isNotEmpty())
                <ul class="flex flex-wrap items-center gap-s-2 text-ink-muted" aria-label="{{ __('catalogue.card.packing') }}">
                    @foreach ($packing as $type)
                        <li title="{{ $type->localized('name') }}">
                            <x-icon :name="$type->icon ?: 'package'" :size="20" />
                            <span class="sr-only">{{ $type->localized('name') }}</span>
                        </li>
                    @endforeach
                </ul>
            @endif
            {{-- Above the stretched title link, so both actions stay clickable. --}}
            <div class="relative z-10 ms-auto flex items-center gap-s-2">
                <x-button :href="$url" variant="ghost" size="sm">{{ __('catalogue.card.details') }}</x-button>
                <a href="{{ $product->quoteUrl($image) }}" data-track="quote_open"
                    class="inline-flex size-11 items-center justify-center rounded-sm bg-accent text-navy-900 transition-colors duration-(--dur-2) hover:bg-accent-hover"
                    aria-label="{{ __('catalogue.card.request_quote_for', ['name' => $name->text]) }}"
                    title="{{ __('catalogue.card.request_quote') }}">
                    <x-icon name="whatsapp" :size="20" />
                </a>
            </div>
        </div>
    </div>
</article>
