{{-- /products: one card for each product, with what to choose and the quotation button (ADR 0025). --}}
<x-layouts.site :title="__('catalogue.index.title')" :description="__('catalogue.index.lead')"
    :image="$categories->first()?->shareImage()?->getAvailableUrl(['og'])">

    <x-page-header :eyebrow="__('catalogue.index.eyebrow')" :title="__('catalogue.index.title')" :lead="__('catalogue.index.lead')" />

    <x-section>
        <x-container size="wide">
            @if ($categories->isEmpty())
                <x-empty-state :title="__('catalogue.index.empty')" icon="package" />
            @else
                <ul class="grid gap-s-6 md:grid-cols-2 lg:grid-cols-3" data-category-grid>
                    @foreach ($categories as $category)
                        <li class="h-full" data-reveal="fade-up" data-reveal-delay="{{ min($loop->index, 3) * 60 }}">
                            <x-product-card :category="$category" :priority="$loop->first" />
                        </li>
                    @endforeach
                </ul>
            @endif
        </x-container>
    </x-section>
</x-layouts.site>
