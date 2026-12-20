{{--
    A page of the site map, built from its blocks (resources/views/blocks/{type}.blade.php).
    Pages that do not open with a hero get the navy page header with their title and summary.
--}}
@php
    use App\Enums\BlockType;

    $blocks = $page->blocks->where('is_visible', true)->values();
    $isHome = $page->slug === 'home';
    $name = $page->localized('title');
    $summary = $page->localized('summary');
    $heroBlock = $blocks->first()?->type === BlockType::Hero ? $blocks->first() : null;

    $title = $page->localized('seo_title')->isEmpty() ? ($isHome ? null : $name->text) : $page->localized('seo_title')->text;
    $description = $page->localized('seo_description')->text
        ?: ($summary->text ?: ($heroBlock?->content()->string('lead') ?? __('site.hero.lead')));
    // Home > this page, and the office on the page that shows it.
    $jsonLd = array_values(array_filter([
        $isHome ? null : \App\Support\StructuredData::breadcrumbs([['label' => __('site.home'), 'url' => route('home')], ['label' => $name->text]]),
        $blocks->contains(fn ($block) => $block->type === BlockType::Contact) ? \App\Support\StructuredData::localBusiness() : null,
    ]));
@endphp
<x-layouts.site :title="$title" :description="$description" :robots="$preview ? 'noindex, nofollow' : null"
    :image="$page->shareImage()?->getAvailableUrl(['og'])" :json-ld="$jsonLd">

    @if ($preview)
        <x-preview-banner :text="__('pages.draft')" :edit-url="\App\Filament\Resources\Pages\PageResource::getUrl('edit', ['record' => $page])" />
    @endif

    @unless ($heroBlock)
        <x-page-header :title="$name->text" :lead="$summary->text ?: null" />
    @endunless

    @foreach ($blocks as $block)
        @include('blocks.'.$block->type->value, ['block' => $block->content(), 'page' => $page, 'position' => $loop->index])
    @endforeach
</x-layouts.site>
