{{--
    Three or four figures that count up once when visible (resources/js/motion.js). The server
    renders the final figure, so without motion it simply shows. stats: SiteSettings::statsFor().
--}}
@props(['stats', 'title' => null])
<x-section theme="dark" padding="tight" {{ $attributes->class('overflow-hidden') }}>
    <x-container size="wide" class="flex flex-col gap-s-7">
        @if ($title && ! $title->isEmpty())
            <x-localized :text="$title" as="h2" class="heading heading-sub text-h4 text-ink-muted" />
        @endif
        <dl @class(['grid gap-s-7 sm:grid-cols-2', 'lg:grid-cols-4' => count($stats) >= 4, 'lg:grid-cols-3' => count($stats) === 3])>
            @foreach ($stats as $stat)
                <div class="flex flex-col-reverse gap-s-2 border-s border-navy-700 ps-s-5">
                    <dt class="text-ink-muted">{{ $stat['label'] }}</dt>
                    <dd class="heading text-h1 leading-none" dir="ltr">
                        <span class="inline-flex items-baseline justify-end gap-1 rtl:flex-row-reverse rtl:justify-start">
                            <span data-count-to="{{ $stat['value'] }}">{{ number_format($stat['value'], $stat['decimals']) }}</span>
                            @if ($stat['suffix'] !== '')
                                <span class="text-h3 text-link">{{ $stat['suffix'] }}</span>
                            @endif
                        </span>
                    </dd>
                </div>
            @endforeach
        </dl>
    </x-container>
</x-section>
