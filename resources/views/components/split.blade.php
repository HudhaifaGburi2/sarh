{{--
    A photo on one side and text on the other. side: start | end, the photo's side in reading
    order (it follows the language). The photo is revealed with a clip on scroll. Without a
    photo, a navy panel with the two rivers from the mark.
--}}
@props(['eyebrow' => null, 'title' => null, 'text' => null, 'image' => null, 'side' => 'start', 'href' => null, 'linkLabel' => null])
@php
    $paragraphs = $text && ! $text->isEmpty() ? preg_split('/\R{2,}/', $text->text) : [];
@endphp
<x-section {{ $attributes }}>
    <x-container size="wide" class="grid items-center gap-s-8 lg:grid-cols-2 lg:gap-s-10">
        <div @class(['lg:order-last' => $side === 'end']) data-reveal="fade">
            <div>
                @if ($image)
                    <x-image :image="$image->responsiveImage()" :alt="$image->alt()" ratio="5/4" sizes="(min-width: 1024px) 46vw, 100vw"
                        :position="$image->objectPosition()" class="rounded-md" />
                @else
                    <div class="theme-dark relative aspect-[5/4] overflow-hidden rounded-md bg-navy-900" aria-hidden="true">
                        <x-motif.horizon-arcs :count="2" class="absolute inset-0 size-full text-navy-700" />
                        <x-motif.rivers class="absolute inset-x-0 bottom-0 h-1/2 w-full" />
                    </div>
                @endif
            </div>
        </div>
        <div class="flex max-w-text flex-col gap-s-5">
            @if ($eyebrow && ! $eyebrow->isEmpty())
                <x-eyebrow>{{ $eyebrow->text }}</x-eyebrow>
            @endif
            @if ($title && ! $title->isEmpty())
                <x-localized :text="$title" as="h2" data-reveal="fade-up" class="heading text-h2" />
            @endif
            @foreach ($paragraphs as $paragraph)
                <p class="text-lg text-ink-muted" @if ($text->isFallback) lang="{{ $text->locale }}" dir="{{ \App\Support\Locales::dir($text->locale) }}" @endif>{{ $paragraph }}</p>
            @endforeach
            @if ($href && $linkLabel)
                <x-button :href="$href" variant="secondary" icon-end="arrow-right" class="mt-s-3 self-start">{{ $linkLabel }}</x-button>
            @endif
        </div>
    </x-container>
</x-section>
