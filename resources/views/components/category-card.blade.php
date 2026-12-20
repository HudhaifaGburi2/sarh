{{--
    Large portrait category card (4:5). The hero photo fills it; on hover the photo scales
    to 1.04 and a product-colour bar grows along the bottom edge. The whole card is one link.
    The base is navy, not the product colour: the light text must stay readable if the photo
    has not loaded (sulfur yellow under sand text would not be).
    category: ProductCategory with grades_count and its media loaded.
--}}
@props(['category', 'priority' => false, 'sizes' => '(min-width: 1024px) 30vw, (min-width: 768px) 45vw, 92vw'])
@php
    $hero = $category->getFirstMedia('hero');
    $name = $category->localized('name');
    $tagline = $category->localized('tagline');
@endphp
<a href="{{ $category->url() }}" wire:navigate.hover data-product="{{ $category->theme() }}"
    {{ $attributes->class('group/card relative isolate flex aspect-[4/5] flex-col justify-end overflow-hidden rounded-md bg-navy-900 text-sand-50 shadow-1') }}>
    @if ($hero)
        {{-- Wrapped: x-image's own box is position: relative. --}}
        <span class="absolute inset-0 -z-10">
            <x-image :image="$hero->responsiveImage()" alt="" :sizes="$sizes" :priority="$priority" ratio="4/5"
                :position="$hero->objectPosition()" class="size-full bg-navy-900!"
                img-class="transition-transform duration-(--dur-4) ease-out group-hover/card:scale-[1.04]" />
        </span>
    @else
        <x-motif.horizon-arcs :count="3" class="absolute inset-0 -z-10 size-full text-product opacity-40" />
    @endif
    {{-- Strong enough under the text for light text on the brightest photo (sulfur yellow). --}}
    <span class="absolute inset-0 -z-10 bg-linear-to-t from-navy-950/95 from-10% via-navy-950/65 via-50% to-navy-950/0" aria-hidden="true"></span>

    <span class="flex flex-col gap-s-3 p-s-6 sm:p-s-7">
        <x-localized :text="$name" class="heading heading-sub text-h3" />
        <x-localized :text="$tagline" class="max-w-[34ch] text-sm text-sand-100" />
        <span class="mt-s-2 flex items-center justify-between gap-s-4 border-t border-sand-50/20 pt-s-4 text-sm font-semibold">
            <span>{{ trans_choice('catalogue.grades_count', $category->grades_count ?? 0, ['count' => $category->grades_count ?? 0]) }}</span>
            <span class="inline-flex items-center gap-s-2">
                {{ __('catalogue.card.view_grades') }}
                <x-icon name="arrow-right" :size="18" class="transition-transform duration-(--dur-3) ease-out group-hover/card:translate-x-1 rtl:group-hover/card:-translate-x-1" />
            </span>
        </span>
    </span>
    <span class="absolute bottom-0 start-0 h-1.5 w-16 bg-product transition-[width] duration-(--dur-4) ease-out group-hover/card:w-full" aria-hidden="true"></span>
</a>
