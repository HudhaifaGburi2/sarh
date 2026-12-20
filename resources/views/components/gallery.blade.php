{{--
    Grade gallery: the main photo with its caption, previous and next, a "3 / 8" counter
    and a thumbnail rail. Swipe on touch (native scroll snapping, so it follows the reading
    direction), arrow keys by reading direction, and a click opens the photo full screen
    (PhotoSwipe, loaded on first use) with a "Request quotation for this" link that carries
    the photo into the quote. photos: Media list; product: the grade.
--}}
@props(['photos', 'product', 'sizes' => '(min-width: 1024px) 56vw, 100vw'])
@php
    $name = $product->localized('name');
    $total = $photos->count();
    $summary = $product->keySpecs()
        // Values are isolated left to right (U+2066 … U+2069) so the Arabic text around them cannot reorder them.
        ->map(fn ($spec) => $spec->definition->localized('label')->keepUnits()->text.' '.($spec->hasText() ? $spec->localized('value_text')->text : "\u{2066}".str_replace(' ', "\u{00A0}", $spec->displayWithUnit())."\u{2069}"))
        ->implode(\App\Support\Locales::listSeparator(app()->getLocale()));
    $labels = [
        'close' => __('catalogue.lightbox.close'),
        'zoom' => __('catalogue.lightbox.zoom'),
        'previous' => __('catalogue.lightbox.previous'),
        'next' => __('catalogue.lightbox.next'),
        'error' => __('catalogue.lightbox.error'),
        'quote' => __('catalogue.lightbox.quote'),
        'title' => $name->text,
        'summary' => $summary,
    ];
@endphp
@if ($total === 0)
    <div {{ $attributes->class('relative flex aspect-[4/3] items-end overflow-hidden rounded-md bg-product p-s-6 text-product-ink') }} data-product="{{ $product->category->theme() }}">
        <x-motif.horizon-arcs :count="3" class="absolute inset-0 size-full opacity-25" />
        <p class="relative text-sm font-semibold">{{ __('catalogue.grade.no_photos') }}</p>
    </div>
@else
    <section x-data="gallery({ total: {{ $total }} })" x-on:keydown="onKey($event)" data-gallery
        data-lightbox="{{ json_encode($labels, JSON_UNESCAPED_UNICODE) }}"
        aria-roledescription="carousel" aria-label="{{ __('catalogue.grade.gallery', ['name' => $name->text]) }}"
        {{ $attributes->class('flex min-w-0 flex-col gap-s-3') }}>
        <div class="relative">
            <ul x-ref="track" class="scrollbar-none flex snap-x snap-mandatory overflow-x-auto overscroll-x-contain rounded-md bg-surface-alt">
                @foreach ($photos as $photo)
                    @php
                        $full = $photo->lightboxImage();
                        $caption = $photo->localized('caption');
                    @endphp
                    <li class="w-full shrink-0 snap-start snap-always" data-slide
                        data-src="{{ $full['src'] }}" data-width="{{ $full['width'] }}" data-height="{{ $full['height'] }}"
                        data-alt="{{ $photo->localized('alt') }}"
                        data-caption="{{ $caption }}" data-caption-lang="{{ $caption->locale }}"
                        data-quote="{{ $product->quoteUrl($photo) }}" data-media-id="{{ $photo->getKey() }}"
                        aria-roledescription="slide" aria-label="{{ __('catalogue.grade.photo_counter', ['current' => $loop->iteration, 'total' => $total]) }}">
                        <figure class="flex flex-col">
                            <button type="button" class="block w-full cursor-zoom-in" x-on:click="open({{ $loop->index }})"
                                aria-label="{{ __('catalogue.grade.open_photo', ['number' => $loop->iteration]) }}">
                                <x-image :image="$photo->responsiveImage()" :alt="$photo->localized('alt')->text" :sizes="$sizes" ratio="4/3"
                                    :priority="$loop->first" :position="$photo->objectPosition()" />
                            </button>
                        </figure>
                    </li>
                @endforeach
            </ul>

            @if ($total > 1)
                <button type="button" x-on:click="prev()" x-bind:disabled="index === 0" disabled data-gallery-prev
                    class="absolute start-s-3 top-1/2 inline-flex size-11 -translate-y-1/2 items-center justify-center rounded-pill bg-navy-900/80 text-sand-50 backdrop-blur-sm transition-opacity duration-(--dur-2) hover:bg-navy-900 disabled:pointer-events-none disabled:opacity-0 max-sm:hidden">
                    <x-icon name="chevron-left" :size="22" />
                    <span class="sr-only">{{ __('catalogue.grade.previous') }}</span>
                </button>
                <button type="button" x-on:click="next()" x-bind:disabled="index === total - 1" data-gallery-next
                    class="absolute end-s-3 top-1/2 inline-flex size-11 -translate-y-1/2 items-center justify-center rounded-pill bg-navy-900/80 text-sand-50 backdrop-blur-sm transition-opacity duration-(--dur-2) hover:bg-navy-900 disabled:pointer-events-none disabled:opacity-0 max-sm:hidden">
                    <x-icon name="chevron-right" :size="22" />
                    <span class="sr-only">{{ __('catalogue.grade.next') }}</span>
                </button>
                <p class="pointer-events-none absolute end-s-3 bottom-s-3 rounded-pill bg-navy-900/80 px-s-3 py-s-1 text-xs font-semibold text-sand-50" data-gallery-counter>
                    <bdi dir="ltr" aria-hidden="true"><span x-text="index + 1">1</span> / {{ $total }}</bdi>
                    <span class="sr-only" aria-live="polite" x-text="@js(__('catalogue.grade.photo_counter', ['current' => '__N__', 'total' => $total])).replace('__N__', index + 1)"></span>
                </p>
            @endif
        </div>

        {{-- The caption of the photo in view. --}}
        @foreach ($photos as $photo)
            @php $caption = $photo->localized('caption'); @endphp
            @unless ($caption->isEmpty())
                <p class="text-sm text-ink-muted" x-show="index === {{ $loop->index }}" @unless ($loop->first) x-cloak @endunless
                    @if ($caption->isFallback) lang="{{ $caption->locale }}" dir="{{ \App\Support\Locales::dir($caption->locale) }}" @endif>{{ $caption->text }}</p>
            @endunless
        @endforeach

        @if ($total > 1)
            <ul class="scrollbar-none flex gap-s-2 overflow-x-auto pb-s-1" aria-label="{{ __('catalogue.grade.thumbs') }}">
                @foreach ($photos as $photo)
                    <li class="shrink-0">
                        <button type="button" x-on:click="go({{ $loop->index }})" data-thumb="{{ $loop->index }}"
                            x-bind:aria-current="index === {{ $loop->index }} ? 'true' : 'false'"
                            aria-current="{{ $loop->first ? 'true' : 'false' }}"
                            class="block overflow-hidden rounded-xs ring-offset-2 ring-offset-bg transition-[box-shadow,opacity] duration-(--dur-2) aria-[current=false]:opacity-70 aria-[current=false]:hover:opacity-100 aria-[current=true]:ring-2 aria-[current=true]:ring-accent">
                            <img src="{{ $photo->thumbnailUrl() }}" alt="" width="80" height="60" loading="lazy" decoding="async"
                                class="h-15 w-20 object-cover" style="object-position: {{ $photo->objectPosition() }}">
                            <span class="sr-only">{{ __('catalogue.grade.photo_counter', ['current' => $loop->iteration, 'total' => $total]) }}</span>
                        </button>
                    </li>
                @endforeach
            </ul>
        @endif
    </section>
@endif
