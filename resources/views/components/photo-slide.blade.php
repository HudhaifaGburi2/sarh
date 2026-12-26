{{-- One picture of a row that is swiped (x-card-photos, x-photo-rail). A tap opens it full screen; resources/js/lightbox.js reads the data. --}}
@props(['photo', 'index', 'total', 'quote' => null, 'priority' => false, 'sizes' => '92vw', 'ratio' => '4/3', 'imageClass' => null, 'imgClass' => null])
@php
    $full = $photo->lightboxImage();
    $caption = $photo->localized('caption');
@endphp
<li {{ $attributes->class('shrink-0 snap-start') }} data-slide data-src="{{ $full['src'] }}" data-width="{{ $full['width'] }}" data-height="{{ $full['height'] }}"
    data-alt="{{ $photo->localized('alt') }}" data-caption="{{ $caption }}" data-caption-lang="{{ $caption->locale }}" @if ($quote) data-quote="{{ $quote }}" @endif
    aria-roledescription="slide" aria-label="{{ __('catalogue.grade.photo_counter', ['current' => $index + 1, 'total' => $total]) }}">
    <button type="button" class="relative block w-full cursor-zoom-in" x-on:click="open({{ $index }})" aria-label="{{ __('catalogue.grade.open_photo', ['number' => $index + 1]) }}">
        <x-image :image="$photo->responsiveImage()" :alt="$photo->localized('alt')->text" :ratio="$ratio" :priority="$priority" :sizes="$sizes" :position="$photo->objectPosition()"
            :class="$imageClass" :img-class="$imgClass" />
        {{ $slot }}
    </button>
</li>
