{{--
    The signature section: each category takes the screen in turn, in its own colour, with its
    photo, three facts read from its grades and a link to them. On wide screens with motion it is
    pinned for one screen per category (CSS sticky; resources/js/story.js picks the panel). On
    phones, with reduced motion or without JavaScript, the panels simply stack.
    panels: App\Pages\Showcase::panels() · title, lead: LocalizedText|null
--}}
@props(['panels', 'title' => null, 'lead' => null])
@php $count = count($panels); @endphp
<section {{ $attributes->class(['showcase relative bg-bg text-ink', 'pt-section' => $title && ! $title->isEmpty()]) }} data-section="light" data-showcase x-data="showcase" style="--panels: {{ $count }}">
    @if ($title && ! $title->isEmpty())
        <x-container size="wide" class="flex flex-col justify-between gap-s-4 pb-s-6 md:flex-row lg:pb-s-8 md:items-end">
            <x-localized :text="$title" as="h2" data-reveal="fade-up" class="heading text-h2" />
            @if ($lead && ! $lead->isEmpty())
                <x-localized :text="$lead" as="p" data-reveal="fade-up" data-reveal-delay="60" class="max-w-[42ch] text-ink-muted" />
            @endif
        </x-container>
    @endif

    <div class="showcase-track">
        <div class="showcase-stage">
            @foreach ($panels as $i => $panel)
                @php $category = $panel['category']; @endphp
                <article class="showcase-panel bg-product text-product-ink" data-product="{{ $category->theme() }}" data-showcase-panel="{{ $i }}"
                    x-bind:data-active="active === {{ $i }}" @if ($i === 0) data-active="true" @endif aria-labelledby="showcase-{{ $category->slug }}">
                    <div class="showcase-media relative overflow-hidden">
                        @if ($panel['image'])
                            <x-image :image="$panel['image']->responsiveImage()" :alt="$panel['image']->alt()" sizes="(min-width: 720px) 50vw, 100vw"
                                :position="$panel['image']->objectPosition()" class="absolute inset-0 size-full" img-class="size-full object-cover" />
                        @else
                            <x-motif.horizon-arcs :count="3" class="absolute inset-0 size-full text-product-ink opacity-25" />
                        @endif
                    </div>
                    <div class="showcase-body flex flex-col justify-center gap-s-4 lg:gap-s-6">
                        <x-localized :text="$panel['name']" as="h3" id="showcase-{{ $category->slug }}" class="heading max-w-[18ch] text-h2 lg:text-h1" />
                        @unless ($panel['tagline']->isEmpty())
                            <x-localized :text="$panel['tagline']" as="p" class="max-w-[40ch] text-lg opacity-90" />
                        @endunless
                        <dl class="mt-s-2 grid grid-cols-[repeat(auto-fit,minmax(6.5rem,1fr))] gap-s-4 lg:mt-0 lg:grid-cols-3 lg:gap-s-5">
                            @foreach ($panel['facts'] as $fact)
                                <div class="flex flex-col gap-s-1 border-t border-current/25 pt-s-3">
                                    <dt class="text-xs">{{ $fact['label'] }}</dt>
                                    <dd class="font-semibold"><bdi>{{ $fact['value'] }}</bdi></dd>
                                </div>
                            @endforeach
                        </dl>
                        <a wire:navigate.hover href="{{ $category->url() }}" class="group/link inline-flex min-h-11 items-center gap-s-2 self-start border-b-2 border-current pb-0.5 font-semibold">
                            {{ __('site.nav.view_grades') }}
                            <x-icon name="arrow-right" :size="18" class="transition-transform duration-(--dur-3) ease-out group-hover/link:translate-x-1 rtl:group-hover/link:-translate-x-1" />
                        </a>
                    </div>
                </article>
            @endforeach

            @if ($count > 1)
                <nav class="showcase-nav" aria-label="{{ __('pages.showcase.nav') }}">
                    <ol class="flex flex-col gap-s-3">
                        @foreach ($panels as $i => $panel)
                            <li>
                                <a href="#showcase-step-{{ $i }}" class="showcase-nav-link" x-bind:aria-current="active === {{ $i }} ? 'step' : null"
                                    data-product="{{ $panel['category']->theme() }}">
                                    <span class="showcase-nav-bar" aria-hidden="true"></span>
                                    <x-localized :text="$panel['name']" class="text-sm" />
                                </a>
                            </li>
                        @endforeach
                    </ol>
                </nav>
            @endif
        </div>

        @foreach ($panels as $i => $panel)
            <span class="showcase-step" id="showcase-step-{{ $i }}" data-showcase-step="{{ $i }}" style="--i: {{ $i }}" aria-hidden="true"></span>
        @endforeach
    </div>
</section>
