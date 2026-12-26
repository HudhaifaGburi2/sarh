{{--
    The pictures at the top of a product card: swipe (native scroll snapping, so it follows the reading direction),
    arrows where there is a mouse, arrow keys, and a tap opens the picture full screen (resources/js/catalogue.js).
    photos: Media list; name: the product; quote: where "Request quotation" in the full screen goes; slot: what stands over the pictures.
--}}
@props(['photos', 'name', 'quote' => null, 'priority' => false, 'sizes' => '92vw'])
@php
    $total = $photos->count();
    $labels = [
        ...collect(['close', 'zoom', 'previous', 'next', 'error', 'quote'])->mapWithKeys(fn ($key) => [$key => __("catalogue.lightbox.{$key}")])->all(),
        'dialog' => __('catalogue.lightbox.dialog', ['name' => $name]),
        'title' => $name,
    ];
@endphp
<div x-data="gallery({ total: {{ $total }} })" x-on:keydown="onKey($event)" data-card-photos="{{ $total }}" data-lightbox="{{ json_encode($labels, JSON_UNESCAPED_UNICODE) }}"
    role="group" @if ($total > 1) aria-roledescription="carousel" @endif aria-label="{{ __('catalogue.grade.gallery', ['name' => $name]) }}" {{ $attributes->class('relative') }}>
    <ul x-ref="track" class="scrollbar-none flex snap-x snap-mandatory overflow-x-auto overscroll-x-contain">
        @foreach ($photos as $photo)
            <x-photo-slide :photo="$photo" :index="$loop->index" :total="$total" :quote="$quote" :priority="$priority && $loop->first" :sizes="$sizes" class="w-full snap-always"
                image-class="bg-navy-900!" img-class="transition-transform duration-(--dur-4) ease-out group-hover/card:scale-[1.03]" />
        @endforeach
    </ul>
    {{ $slot }}
    @if ($total > 1)
        @foreach (['prev' => ['chevron-left', 'previous', 'start-s-3', 'index === 0'], 'next' => ['chevron-right', 'next', 'end-s-3', 'index === total - 1']] as $move => [$icon, $label, $side, $off])
            <button type="button" x-on:click="{{ $move }}()" x-bind:disabled="{{ $off }}" @disabled($move === 'prev') data-card-{{ $move }}
                class="{{ $side }} absolute top-1/2 inline-flex size-11 -translate-y-1/2 items-center justify-center rounded-pill bg-navy-900/80 text-sand-50 backdrop-blur-sm transition-opacity duration-(--dur-2) hover:bg-navy-900 disabled:pointer-events-none disabled:opacity-0 max-sm:hidden">
                <x-icon :name="$icon" :size="22" />
                <span class="sr-only">{{ __("catalogue.grade.{$label}") }}</span>
            </button>
        @endforeach
        <p class="pointer-events-none absolute end-s-3 top-s-3 rounded-pill bg-navy-900/80 px-s-3 py-s-1 text-xs font-semibold text-sand-50" data-card-counter>
            <bdi dir="ltr" aria-hidden="true"><span x-text="index + 1">1</span> / {{ $total }}</bdi>
            <span class="sr-only" aria-live="polite" x-text="@js(__('catalogue.grade.photo_counter', ['current' => '__N__', 'total' => $total])).replace('__N__', index + 1)"></span>
        </p>
    @endif
</div>
