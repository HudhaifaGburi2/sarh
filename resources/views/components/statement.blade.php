{{-- One large sentence that reveals line by line, under the horizon rule. text, lead: LocalizedText --}}
@props(['text', 'lead' => null])
<x-section {{ $attributes }}>
    <x-container size="text" class="flex flex-col items-center gap-s-5 text-center lg:gap-s-7">
        <x-motif.horizon-rule tone="muted" class="w-40" />
        <x-localized :text="$text" as="p" data-reveal="fade-up" class="heading text-h1 max-w-[20ch] leading-heading" />
        @if ($lead && ! $lead->isEmpty())
            <x-localized :text="$lead" as="p" data-reveal="fade-up" data-reveal-delay="80" class="max-w-[52ch] text-lg text-ink-muted" />
        @endif
    </x-container>
</x-section>
