{{--
    Breadcrumb trail with BreadcrumbList JSON-LD. items: [['label' => …, 'url' => …], …];
    Home is added first, and the last item is the current page (no link).
--}}
@props(['items' => [], 'home' => true])
@php
    $trail = $home ? [['label' => __('site.home'), 'url' => route('home')], ...$items] : $items;
    $jsonLd = [
        '@context' => 'https://schema.org',
        '@type' => 'BreadcrumbList',
        'itemListElement' => collect($trail)->values()->map(fn ($crumb, $i) => array_filter([
            '@type' => 'ListItem',
            'position' => $i + 1,
            'name' => $crumb['label'],
            'item' => $crumb['url'] ?? url()->current(),
        ]))->all(),
    ];
@endphp
<nav aria-label="{{ __('ui.breadcrumb') }}" {{ $attributes->class('text-xs') }}>
    <ol class="flex flex-wrap items-center gap-s-1">
        @foreach ($trail as $crumb)
            <li class="inline-flex items-center gap-s-1">
                @if ($loop->last)
                    <span aria-current="page" class="font-semibold">{{ $crumb['label'] }}</span>
                @else
                    <a href="{{ $crumb['url'] }}" class="inline-flex min-h-11 items-center text-ink-muted underline-offset-4 hover:text-ink hover:underline">
                        @if ($loop->first && $home)<x-icon name="house" :size="16" class="me-s-1" />@endif{{ $crumb['label'] }}
                    </a>
                    <x-icon name="chevron-right" :size="14" class="text-ink-subtle" />
                @endif
            </li>
        @endforeach
    </ol>
</nav>
<script type="application/ld+json">{!! json_encode($jsonLd, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) !!}</script>
