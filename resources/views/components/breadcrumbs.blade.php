{{--
    Breadcrumb trail with BreadcrumbList JSON-LD. items: [['label' => …, 'url' => …], …];
    Home is added first, and the last item is the current page (no link).
    inverse: on a coloured band, the links take the band's text colour.
--}}
@props(['items' => [], 'home' => true, 'inverse' => false])
@php
    $trail = $home ? [['label' => __('site.home'), 'url' => route('home')], ...$items] : $items;
@endphp
<nav aria-label="{{ __('ui.breadcrumb') }}" {{ $attributes->class('text-xs') }}>
    <ol class="flex flex-wrap items-center gap-s-1">
        @foreach ($trail as $crumb)
            <li class="inline-flex items-center gap-s-1">
                @if ($loop->last)
                    <span aria-current="page" class="font-semibold">{{ $crumb['label'] }}</span>
                @else
                    <a href="{{ $crumb['url'] }}" @class(['inline-flex min-h-11 items-center underline-offset-4 hover:underline', 'text-ink-muted hover:text-ink' => ! $inverse])>
                        @if ($loop->first && $home)<x-icon name="house" :size="16" class="me-s-1" />@endif{{ $crumb['label'] }}
                    </a>
                    <x-icon name="chevron-right" :size="14" @class(['text-ink-subtle' => ! $inverse]) />
                @endif
            </li>
        @endforeach
    </ol>
</nav>
<x-json-ld :data="\App\Support\StructuredData::breadcrumbs($trail)" />
