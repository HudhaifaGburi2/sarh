{{--
    Numbered features (01, 02 …) under a top rule, beside their heading. For a list that reads
    in order: steps, or the four reasons to work with us. items: list of [title, text] LocalizedText.
--}}
@props(['eyebrow' => null, 'title' => null, 'items' => [], 'theme' => 'light'])
<x-section :theme="$theme" {{ $attributes }}>
    <x-container size="wide" class="grid gap-s-7 lg:grid-cols-[minmax(0,5fr)_minmax(0,7fr)] lg:gap-s-10">
        <div class="flex flex-col gap-s-4 lg:sticky lg:top-[calc(var(--nav-h-compact)+var(--s-7))] lg:self-start">
            @if ($eyebrow && ! $eyebrow->isEmpty())
                <x-eyebrow>{{ $eyebrow->text }}</x-eyebrow>
            @endif
            @if ($title && ! $title->isEmpty())
                <x-localized :text="$title" as="h2" data-reveal="fade-up" class="heading text-h2 max-w-[16ch]" />
            @endif
        </div>
        <ol class="grid gap-x-s-7 gap-y-s-6 sm:grid-cols-2 sm:gap-y-s-8">
            @foreach ($items as [$itemTitle, $itemText])
                <li class="border-t-2 border-ink pt-s-4 max-sm:grid max-sm:grid-cols-[2.25rem_minmax(0,1fr)] max-sm:gap-y-s-1 sm:flex sm:flex-col sm:gap-s-3 sm:pt-s-5" data-reveal="fade-up" data-reveal-delay="{{ ($loop->index % 2) * 60 }}">
                    <span class="text-sm font-semibold text-link max-sm:row-span-2 max-sm:pt-0.5" aria-hidden="true"><x-ltr>{{ sprintf('%02d', $loop->iteration) }}</x-ltr></span>
                    <x-localized :text="$itemTitle" as="h3" class="heading heading-sub text-h4" />
                    @unless ($itemText->isEmpty())
                        <x-localized :text="$itemText" as="p" class="text-ink-muted" />
                    @endunless
                </li>
            @endforeach
        </ol>
    </x-container>
</x-section>
