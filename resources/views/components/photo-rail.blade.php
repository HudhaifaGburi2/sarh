{{-- Photos in a row that is swiped or moved with the arrows; a tap opens one full screen. photos: Media list; upright: narrow cards for upright photos --}}
@props(['photos', 'title' => null, 'lead' => null, 'upright' => false, 'theme' => 'alt'])
@php
    $total = count($photos);
    // One or two fill the width.
    [$width, $sizes] = match (true) {
        $upright => ['w-[min(17rem,70vw)]', '(min-width: 768px) 17rem, 70vw'],
        $total <= 2 => ['w-[min(39rem,82vw)]', '(min-width: 768px) 39rem, 82vw'],
        default => ['w-[min(28rem,82vw)]', '(min-width: 768px) 28rem, 82vw'],
    };
    $name = $title && ! $title->isEmpty() ? $title->text : __('pages.photos.gallery');
    $labels = [
        ...collect(['close', 'zoom', 'previous', 'next', 'error'])->mapWithKeys(fn ($key) => [$key => __("catalogue.lightbox.{$key}")])->all(),
        'dialog' => $name,
        'title' => $name,
    ];
@endphp
<x-section :theme="$theme" {{ $attributes->class('overflow-hidden') }} x-data="rail" data-photo-rail data-lightbox="{{ json_encode($labels, JSON_UNESCAPED_UNICODE) }}">
    <x-container size="wide" class="pb-s-6">
        <div class="flex flex-wrap items-end justify-between gap-s-4">
            <div class="flex flex-col gap-s-2">
                @if ($title && ! $title->isEmpty())
                    <x-localized :text="$title" as="h2" data-reveal="fade-up" class="heading text-h2" />
                @endif
                @if ($lead && ! $lead->isEmpty())
                    <x-localized :text="$lead" as="p" class="max-w-[46ch] text-ink-muted" />
                @endif
            </div>
            <div class="flex items-center gap-s-3" x-show="!(atStart && atEnd)">
                <button type="button" class="rail-button pointer-coarse:hidden" x-on:click="move(-1)" x-bind:disabled="atStart" aria-label="{{ __('pages.photos.previous') }}">
                    <x-icon name="chevron-left" :size="20" />
                </button>
                <button type="button" class="rail-button pointer-coarse:hidden" x-on:click="move(1)" x-bind:disabled="atEnd" aria-label="{{ __('pages.photos.next') }}">
                    <x-icon name="chevron-right" :size="20" />
                </button>
            </div>
        </div>
    </x-container>
    <ul x-ref="track" x-on:scroll.passive="update()" aria-label="{{ $name }}" class="rail-track flex snap-x snap-mandatory gap-s-5 overflow-x-auto scroll-smooth pb-s-2">
        @foreach ($photos as $photo)
            <x-photo-slide :photo="$photo" :index="$loop->index" :total="$total" :sizes="$sizes" :ratio="$upright ? '3/4' : '4/3'" class="{{ $width }} overflow-hidden rounded-md shadow-1">
                @unless ($photo->localized('caption')->isEmpty())
                    <span class="absolute inset-x-0 bottom-0 bg-linear-to-t from-navy-950/90 to-navy-950/0 px-s-5 pt-s-8 pb-s-4 text-start text-sm font-semibold text-sand-50">
                        <x-localized :text="$photo->localized('caption')" />
                    </span>
                @endunless
            </x-photo-slide>
        @endforeach
    </ul>
</x-section>
