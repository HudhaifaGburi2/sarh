{{-- A horizontal rail of grade cards with previous and next buttons; swipe or scroll on touch. grades: Collection<Product> --}}
@props(['grades', 'title' => null])
<x-section theme="alt" {{ $attributes->class('overflow-hidden') }} x-data="rail">
    <x-container size="wide" class="pb-s-6">
        <div class="flex flex-wrap items-end justify-between gap-s-4">
            @if ($title && ! $title->isEmpty())
                <x-localized :text="$title" as="h2" data-reveal="fade-up" class="heading text-h2" />
            @endif
            <div class="flex items-center gap-s-3">
                <x-button variant="link" :href="route('products.index')">{{ __('pages.rail.all') }}</x-button>
                <button type="button" class="rail-button pointer-coarse:hidden" x-on:click="move(-1)" x-bind:disabled="atStart" aria-label="{{ __('pages.rail.previous') }}">
                    <x-icon name="chevron-left" :size="20" />
                </button>
                <button type="button" class="rail-button pointer-coarse:hidden" x-on:click="move(1)" x-bind:disabled="atEnd" aria-label="{{ __('pages.rail.next') }}">
                    <x-icon name="chevron-right" :size="20" />
                </button>
            </div>
        </div>
    </x-container>
    <ul x-ref="track" x-on:scroll.passive="update()" data-rail-track
        class="rail-track flex snap-x snap-mandatory gap-s-5 overflow-x-auto scroll-smooth pb-s-2">
        @foreach ($grades as $grade)
            <li class="flex w-[min(21rem,82vw)] shrink-0 snap-start" data-reveal="fade-up" data-reveal-delay="{{ min($loop->index, 3) * 60 }}">
                <x-grade-card :product="$grade" class="w-full" sizes="(min-width: 768px) 21rem, 82vw" />
            </li>
        @endforeach
    </ul>
</x-section>
