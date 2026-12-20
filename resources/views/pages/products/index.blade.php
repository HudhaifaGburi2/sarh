{{-- /products: the categories as large portrait cards under a short introduction. --}}
<x-layouts.site :title="__('catalogue.index.title')" :description="__('catalogue.index.lead')">
    <x-slot:head>
        <x-social-meta :title="__('catalogue.index.title')" :description="__('catalogue.index.lead')"
            :image="$categories->first()?->shareImage()?->getAvailableUrl(['og'])" />
    </x-slot:head>

    <x-page-header :eyebrow="__('catalogue.index.eyebrow')" :title="__('catalogue.index.title')" :lead="__('catalogue.index.lead')" />

    <x-section>
        <x-container size="wide">
            @if ($categories->isEmpty())
                <x-empty-state :title="__('catalogue.index.empty')" icon="package" />
            @else
                <ul class="grid gap-s-6 md:grid-cols-2 lg:grid-cols-3" data-category-grid>
                    @foreach ($categories as $category)
                        <li data-reveal="fade-up" data-reveal-delay="{{ $loop->index * 100 }}">
                            <x-category-card :category="$category" :priority="$loop->first" />
                        </li>
                    @endforeach
                </ul>
            @endif
        </x-container>
    </x-section>
</x-layouts.site>
