{{--
    Living design-system documentation. Staff only, noindex. Every component in every
    state, light and dark; switch language in the header to see AR and EN.
    Step 1 covers foundations, motifs, buttons, nav and footer; step 2 completes the library.
--}}
@php
    $locale = app()->getLocale();
    $sample = $locale === 'ar'
        ? ['h' => 'بيتومين بمواصفات معتمدة', 'p' => 'درجة الاختراق', 'grade' => '60/70', 'std' => 'ASTM D946']
        : ['h' => 'Bitumen to a certified specification', 'p' => 'Penetration grade', 'grade' => '60/70', 'std' => 'ASTM D946'];
@endphp
<x-layouts.site title="Component library" robots="noindex, nofollow">
    <x-page-header eyebrow="Design system" title="Component library"
        lead="Every component reads resources/css/tokens.css. Switch language in the header to check Arabic (RTL) and English (LTR)." />

    <x-section>
        <x-container size="wide" class="flex flex-col gap-s-9">

            {{-- Colour --}}
            <div class="flex flex-col gap-s-6">
                <x-heading :level="2">Colour</x-heading>
                <p dir="auto" class="max-w-text text-ink-muted">Weight a layout about 60% navy or white, 25% sand, 10% teal, 5% amber. One amber accent per screen. Product colours appear only on their own product.</p>
                @foreach ($palette as $group => $names)
                    <div class="flex flex-col gap-s-2">
                        <h3 class="text-sm font-semibold capitalize">{{ $group }}</h3>
                        <div class="grid grid-cols-2 gap-s-3 sm:grid-cols-4 lg:grid-cols-7">
                            @foreach ($names as $name)
                                <figure class="overflow-hidden rounded-md border border-border bg-surface">
                                    <div class="h-16" style="background-color: var(--{{ $name }})"></div>
                                    <figcaption class="flex flex-col p-s-2 text-2xs">
                                        <span dir="ltr" class="ltr font-semibold">--{{ $name }}</span>
                                        <span dir="ltr" class="ltr text-ink-muted">{{ $tokens[$name] }}</span>
                                    </figcaption>
                                </figure>
                            @endforeach
                        </div>
                    </div>
                @endforeach
                <div class="flex flex-col gap-s-2">
                    <h3 class="text-sm font-semibold">Semantic roles (light, then inside .theme-dark)</h3>
                    @foreach (['', 'theme-dark'] as $theme)
                        <div @class(['grid grid-cols-2 gap-s-2 rounded-md p-s-3 sm:grid-cols-4 lg:grid-cols-8', $theme, 'bg-bg' => ! $theme, 'bg-navy-900' => $theme])>
                            @foreach ($semantic as $name)
                                <div class="flex items-center gap-s-2 text-2xs text-ink">
                                    <span class="size-5 shrink-0 rounded-xs ring-1 ring-border" style="background-color: var(--{{ $name }})"></span>
                                    <span dir="ltr" class="ltr truncate">{{ $name }}</span>
                                </div>
                            @endforeach
                        </div>
                    @endforeach
                </div>
                <div class="grid gap-s-3 sm:grid-cols-3">
                    @foreach (array_keys(config('sarh.divisions')) as $product)
                        <div data-product="{{ $product }}" class="flex h-24 flex-col justify-end rounded-md bg-product p-s-4 text-product-ink">
                            <span dir="ltr" class="ltr text-xs font-semibold">[data-product="{{ $product }}"]</span>
                        </div>
                    @endforeach
                </div>
            </div>

            {{-- Type --}}
            <div class="flex flex-col gap-s-6">
                <x-heading :level="2">Type</x-heading>
                <x-library.demo title="Headings" note="Arabic: Noto Kufi Arabic 800 (levels 1–2) and 700 (3–4). English: IBM Plex Sans Arabic SemiBold, never Kufi.">
                    <div class="flex flex-col gap-s-4">
                        <x-heading :level="1">{{ $sample['h'] }}</x-heading>
                        <x-heading :level="2">{{ $sample['h'] }}</x-heading>
                        <x-heading :level="3">{{ $sample['h'] }}</x-heading>
                        <x-heading :level="4">{{ $sample['h'] }}</x-heading>
                    </div>
                </x-library.demo>
                <x-library.demo title="Display (hero only)" single>
                    <x-heading :level="1" display class="leading-heading ltr:leading-tight">{{ config('sarh.tagline.'.$locale) }}</x-heading>
                </x-library.demo>
                <x-library.demo title="Body sizes and eyebrows">
                    <div class="flex flex-col gap-s-3">
                        <x-eyebrow>Bitumen · ASTM D946</x-eyebrow>
                        <x-eyebrow>البيتومين والكبريت</x-eyebrow>
                        @foreach (['text-xl', 'text-lg', 'text-md', 'text-sm', 'text-xs', 'text-2xs'] as $size)
                            <p class="{{ $size }}"><span dir="ltr" class="ltr me-s-2 text-ink-muted">{{ $size }}</span>{{ $sample['p'] }} <x-ltr>{{ $sample['grade'] }}</x-ltr>, {{ $sample['std'] }}</p>
                        @endforeach
                    </div>
                </x-library.demo>
                <x-library.demo title="LTR codes inside Arabic text (x-ltr)">
                    <p class="text-md">رقم العرض <x-ltr>SO-20261219-JOR-000003-O</x-ltr> لدرجة <x-ltr>60/70</x-ltr>، الهاتف <x-ltr>+964 770 000 0000</x-ltr>.</p>
                </x-library.demo>
            </div>

            {{-- Space, shape, depth, motion --}}
            <div class="flex flex-col gap-s-6">
                <x-heading :level="2">Space, shape, depth, motion</x-heading>
                <x-library.demo title="Space scale (4px base)" single>
                    <div class="flex flex-col gap-s-2">
                        @foreach (range(1, 11) as $n)
                            <div class="flex items-center gap-s-4 text-2xs">
                                <span dir="ltr" class="ltr w-16 shrink-0 text-ink-muted">--s-{{ $n }} {{ $tokens['s-'.$n] }}</span>
                                <span class="h-3 rounded-xs bg-teal-600" style="width: var(--s-{{ $n }})"></span>
                            </div>
                        @endforeach
                    </div>
                </x-library.demo>
                <x-library.demo title="Radius and shadow" single>
                    <div class="flex flex-wrap gap-s-5">
                        @foreach (['xs', 'sm', 'md', 'lg', 'xl', 'pill'] as $r)
                            <div class="flex size-24 items-end justify-center border border-border bg-surface pb-s-2 text-2xs" style="border-radius: var(--radius-{{ $r }})"><span dir="ltr" class="ltr">{{ $r }}</span></div>
                        @endforeach
                        @foreach ([1, 2, 3] as $sh)
                            <div class="flex size-24 items-end justify-center rounded-md bg-surface pb-s-2 text-2xs" style="box-shadow: var(--shadow-{{ $sh }})"><span dir="ltr" class="ltr">shadow-{{ $sh }}</span></div>
                        @endforeach
                    </div>
                </x-library.demo>
                <x-library.demo title="Motion" note="Durations collapse to 0ms under prefers-reduced-motion." single>
                    <dl class="grid grid-cols-2 gap-x-s-6 gap-y-s-1 text-xs sm:grid-cols-3" dir="ltr">
                        @foreach (['dur-1', 'dur-2', 'dur-3', 'dur-4', 'dur-5', 'dur-hero', 'ease-out', 'ease-in-out', 'ease-std', 'stagger', 'reveal-distance', 'parallax-max'] as $m)
                            <div class="flex gap-s-2"><dt class="font-semibold">--{{ $m }}</dt><dd class="text-ink-muted">{{ $tokens[$m] }}</dd></div>
                        @endforeach
                    </dl>
                </x-library.demo>
            </div>

            {{-- Brand motifs --}}
            <div class="flex flex-col gap-s-6">
                <x-heading :level="2">Brand motifs</x-heading>
                <x-library.demo title="Horizon rule with the sunrise dot" note="dot: center | start | end">
                    <div class="flex flex-col gap-s-5">
                        <x-motif.horizon-rule dot="center" />
                        <x-motif.horizon-rule dot="start" tone="muted" />
                        <x-motif.horizon-rule dot="end" />
                    </div>
                </x-library.demo>
                <x-library.demo title="Horizon arcs" note="1 to 3 thin arcs, currentColor">
                    <div class="grid grid-cols-3 gap-s-3 text-navy-300">
                        @foreach ([1, 2, 3] as $count)
                            <div class="relative h-28 overflow-hidden rounded-sm border border-border">
                                <x-motif.horizon-arcs :count="$count" class="absolute inset-0 size-full" />
                            </div>
                        @endforeach
                    </div>
                </x-library.demo>
                <x-library.demo title="Converging rivers, base band, mark">
                    <div class="flex flex-col gap-s-5">
                        <x-motif.rivers class="h-20 w-full" />
                        <x-motif.base-band />
                        <x-motif.mark class="w-20 text-ink" />
                    </div>
                </x-library.demo>
                <x-library.demo title="Landscape (hero and campaigns only)" single>
                    <div class="theme-dark overflow-hidden rounded-md bg-navy-900">
                        <x-motif.landscape class="mx-auto h-auto w-full max-w-md" />
                    </div>
                </x-library.demo>
                <x-library.demo title="Logos" note="Reverse on navy, colour on light. Minimum width 160px. Never stretched or recoloured.">
                    <div class="flex flex-wrap items-center gap-s-6">
                        <x-logo variant="color" class="in-[.theme-dark]:hidden" />
                        <x-logo variant="reverse" class="hidden in-[.theme-dark]:block" />
                        <x-logo lockup="stacked" variant="color" :width="160" class="in-[.theme-dark]:hidden" />
                        <x-logo lockup="stacked" variant="reverse" :width="160" class="hidden in-[.theme-dark]:block" />
                        <x-logo lockup="mark" variant="color" :width="56" class="in-[.theme-dark]:hidden" />
                        <x-logo lockup="mark" variant="reverse" :width="56" class="hidden in-[.theme-dark]:block" />
                    </div>
                </x-library.demo>
            </div>

            {{-- Buttons --}}
            <div class="flex flex-col gap-s-6">
                <x-heading :level="2">Buttons</x-heading>
                @foreach (['primary', 'secondary', 'ghost', 'link', 'whatsapp'] as $variant)
                    <x-library.demo :title="ucfirst($variant)">
                        <div class="flex flex-wrap items-center gap-s-3">
                            @foreach (['sm', 'md', 'lg'] as $size)
                                <x-button :variant="$variant" :size="$size">{{ __('site.cta.request_quotation') }}</x-button>
                            @endforeach
                            <x-button :variant="$variant" icon-end="arrow-right">{{ __('site.cta.explore_products') }}</x-button>
                            <x-button :variant="$variant" loading>{{ __('site.cta.request_quotation') }}</x-button>
                            <x-button :variant="$variant" disabled>{{ __('site.cta.request_quotation') }}</x-button>
                        </div>
                    </x-library.demo>
                @endforeach
            </div>

            {{-- Icons --}}
            <div class="flex flex-col gap-s-6">
                <x-heading :level="2">Icons</x-heading>
                <x-library.demo title="Sprite icons" note="Lucide-style 1.5px stroke. Directional icons mirror in RTL. Brand glyphs only link to their service.">
                    <ul class="grid grid-cols-3 gap-s-3 sm:grid-cols-5 lg:grid-cols-6">
                        @foreach ($icons as $icon)
                            <li class="flex flex-col items-center gap-s-1 text-2xs text-ink-muted">
                                <x-icon :name="$icon" :size="24" class="text-ink" />
                                <span dir="ltr" class="ltr">{{ $icon }}</span>
                            </li>
                        @endforeach
                    </ul>
                </x-library.demo>
            </div>

            {{-- Navigation --}}
            <div class="flex flex-col gap-s-6">
                <x-heading :level="2">Navigation and footer</x-heading>
                <x-library.demo title="Language switch" note="Keeps the same page and sets lang and dir.">
                    <x-lang-switch />
                </x-library.demo>
                <p class="max-w-text text-ink-muted">The header (transparent over the page header, solid navy after 80px of scroll, products mega-menu, mobile sheet) and the footer are live on this page.</p>
            </div>
        </x-container>
    </x-section>
</x-layouts.site>
