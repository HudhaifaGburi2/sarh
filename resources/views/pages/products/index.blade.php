{{--
    /products: one card for each product, with what to choose and the quotation button (ADR 0025). The words above the cards
    and the blocks below them, such as the photos from our sites, are those of the page in Admin › Pages.
--}}
@php
    $text = fn (string $field, string $else) => $page && ! $page->localized($field)->isEmpty() ? $page->localized($field)->text : $else;
    $title = $text('title', __('catalogue.index.title'));
    $lead = $text('summary', __('catalogue.index.lead'));
    // Two products fill the row as two large cards.
    $isPair = $categories->count() <= 2;
@endphp
<x-layouts.site :bar="false" :title="$text('seo_title', $title)" :description="$text('seo_description', $lead)"
    :image="$categories->first()?->shareImage()?->getAvailableUrl(['og'])">

    <x-page-header :eyebrow="__('catalogue.index.eyebrow')" :title="$title" :lead="$lead" />

    <x-section>
        <x-container size="wide">
            @if ($categories->isEmpty())
                <x-empty-state :title="__('catalogue.index.empty')" icon="package" />
            @else
                <ul @class(['grid grid-cols-1 gap-s-6 tablet:grid-cols-2', 'lg:grid-cols-3' => ! $isPair]) data-category-grid>
                    @foreach ($categories as $category)
                        <li class="h-full" data-reveal="fade-up" data-reveal-delay="{{ min($loop->index, 3) * 60 }}">
                            <x-product-card :category="$category" :priority="$loop->first" :sizes="$isPair ? '(min-width: 720px) 45vw, 92vw' : '(min-width: 1024px) 30vw, (min-width: 720px) 45vw, 92vw'" />
                        </li>
                    @endforeach
                </ul>
            @endif
        </x-container>
    </x-section>

    @foreach ($page?->blocks->where('is_visible', true) ?? [] as $block)
        @include('blocks.'.$block->type->value, ['block' => $block->content(), 'page' => $page, 'position' => $loop->iteration])
    @endforeach
</x-layouts.site>
