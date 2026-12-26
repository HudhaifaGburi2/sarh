{{--
    Full-screen opening section. Media layer: the photo (slow 1.0 → 1.06 zoom), and the film
    on top of it once resources/js/story.js decides the connection can take it (not on Save-Data,
    4G only, never with reduced motion). Without a photo, the landscape from the mark.
    image: Media|null · film: Media|null · eyebrow, title, lead: LocalizedText
--}}
@props(['eyebrow' => null, 'title', 'lead' => null, 'image' => null, 'film' => null, 'next' => null])
<x-section theme="dark" padding="none" data-hero {{ $attributes->class(['flex min-h-svh overflow-hidden', 'items-end' => $image, 'flex-col lg:flex-row lg:items-end' => ! $image]) }}>
    <div class="absolute inset-0" aria-hidden="true">
        @if ($image)
            <x-image :image="$image->responsiveImage()" alt="" :priority="true" sizes="100vw" :position="$image->objectPosition()"
                class="hero-media absolute inset-0 size-full" img-class="size-full object-cover" />
            @if ($film)
                <video class="hero-film absolute inset-0 size-full object-cover" x-data="heroFilm" muted loop playsinline preload="none"
                    poster="{{ $image->getAvailableUrl(['large-jpg', 'card-jpg']) }}" data-hero-film data-src="{{ $film->getUrl() }}" data-type="{{ $film->mime_type }}"></video>
            @endif
            {{-- Flat navy scrim: the brand has no gradients; text sits in the lower, darker band. --}}
            <span class="absolute inset-0 bg-navy-950/55"></span>
        @else
            <x-motif.landscape class="absolute bottom-0 end-0 h-auto w-[min(760px,92vw)] hidden opacity-90 short:block short:w-[46vw] lg:block" />
        @endif
        <x-motif.horizon-arcs :count="3" class="absolute inset-x-0 bottom-0 h-[70%] w-full text-sand-50/10" />
    </div>

    <x-container size="wide" :class="$image ? 'relative flex flex-col gap-s-5 pt-[calc(var(--nav-h)+var(--s-9))] pb-s-8 lg:pb-s-10'
        : 'relative flex flex-1 flex-col justify-center gap-s-4 pt-[calc(var(--nav-h)+var(--s-5))] pb-s-6 tablet:gap-s-5 lg:flex-none lg:pt-[calc(var(--nav-h)+var(--s-9))] lg:pb-s-10 short:pt-[calc(var(--nav-h)+var(--s-2))]'">
        {{-- data-intro, not data-reveal: the first screen is animated by CSS as soon as it is
             painted, without waiting for the script bundle (the heading is the page's LCP).
             The words are split here for the same reason. --}}
        @if ($eyebrow && ! $eyebrow->isEmpty())
            <x-eyebrow data-intro>{{ $eyebrow->text }}</x-eyebrow>
        @endif
        <x-heading :level="1" display data-intro="words" style="--intro-delay: 120ms" class="max-w-[13ch] short:text-h2 leading-heading ltr:leading-tight">
            <span @if ($title->isFallback) lang="{{ $title->locale }}" dir="{{ \App\Support\Locales::dir($title->locale) }}" @endif>@foreach (preg_split('/(\s+)/u', $title->text, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY) as $part)@if (trim($part) === ''){{ ' ' }}@else<span class="intro-word" style="--i: {{ intdiv($loop->index, 2) }}">{{ $part }}</span>@endif@endforeach</span>
        </x-heading>
        @if ($lead && ! $lead->isEmpty())
            <x-localized :text="$lead" as="p" data-intro style="--intro-delay: 420ms" class="max-w-[46ch] text-lg text-ink-muted" />
        @endif
        <div data-intro style="--intro-delay: 560ms" class="actions mt-s-3" data-page-actions>
            <x-button :href="route('products.index')" size="lg" icon-end="arrow-right">{{ __('site.cta.explore_products') }}</x-button>
            <x-button :href="route('quote.create')" variant="ghost" size="lg" data-track="quote_open">{{ __('site.cta.request_quotation') }}</x-button>
        </div>
    </x-container>

    {{-- Phones and tablets: the sun comes up over the two rivers, right under the buttons. --}}
    @unless ($image)
        <x-motif.sunrise class="relative h-auto w-full shrink-0 lg:hidden short:hidden" />
    @endunless

    @if ($next)
        <a href="#{{ $next }}" class="scroll-cue absolute bottom-s-4 end-s-4 hidden min-w-11 flex-col items-center gap-s-2 p-s-2 text-xs text-ink-muted lg:flex" data-scroll-cue>
            <span class="scroll-cue-line" aria-hidden="true"></span>
            {{ __('site.scroll') }}
        </a>
    @endif
</x-section>
