{{--
    Inspection partners and certification bodies. Only real ones (Settings › Company): with none
    set, the block renders nothing. partners: list of {name, url?, logo?} (logo on the public disk).
--}}
@props(['partners', 'title' => null])
<x-section padding="tight" {{ $attributes->class('border-y border-border') }}>
    <x-container size="wide" class="flex flex-col gap-s-6 md:flex-row md:items-center md:gap-s-9">
        @if ($title && ! $title->isEmpty())
            <x-localized :text="$title" as="h2" class="heading heading-sub shrink-0 text-h4" />
        @endif
        <ul class="flex flex-wrap items-center gap-x-s-9 gap-y-s-5">
            @foreach ($partners as $partner)
                @php
                    $logo = filled($partner['logo'] ?? null) ? \Illuminate\Support\Facades\Storage::disk('public')->url($partner['logo']) : null;
                    $tag = filled($partner['url'] ?? null) ? 'a' : 'span';
                @endphp
                <li>
                    <{{ $tag }} @if ($tag === 'a') href="{{ $partner['url'] }}" target="_blank" rel="noopener" @endif class="flex items-center text-ink-muted transition-colors duration-(--dur-2) hover:text-ink">
                        @if ($logo)
                            <img src="{{ $logo }}" alt="{{ $partner['name'] }}" class="h-10 w-auto opacity-80 grayscale transition-opacity duration-(--dur-2) hover:opacity-100" loading="lazy" decoding="async">
                        @else
                            <span lang="en" dir="ltr" class="text-lg font-semibold">{{ $partner['name'] }}</span>
                        @endif
                    </{{ $tag }}>
                </li>
            @endforeach
        </ul>
    </x-container>
</x-section>
