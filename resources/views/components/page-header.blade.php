{{-- Navy page header used under the transparent nav on inner pages. --}}
@props(['eyebrow' => null, 'title', 'lead' => null])
<x-section theme="dark" padding="none" {{ $attributes->class('overflow-hidden') }}>
    <x-motif.horizon-arcs :count="3" class="absolute inset-x-0 bottom-0 h-[80%] w-full text-navy-700" />
    <x-container size="wide" class="relative flex flex-col gap-s-4 pt-[calc(var(--nav-h)+var(--s-6))] pb-s-7 tablet:pt-[calc(var(--nav-h)+var(--s-8))] tablet:pb-s-8 lg:pt-[calc(var(--nav-h)+var(--s-9))] lg:pb-s-9">
        @if ($eyebrow)
            <x-eyebrow>{{ $eyebrow }}</x-eyebrow>
        @endif
        <x-heading :level="1" class="max-w-[18ch]">{{ $title }}</x-heading>
        @if ($lead)
            <p dir="auto" class="max-w-text text-lg text-ink-muted">{{ $lead }}</p>
        @endif
        {{ $slot }}
    </x-container>
</x-section>
