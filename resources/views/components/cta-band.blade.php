{{-- Navy band that closes a page: a question, one line, and the actions in the slot. --}}
@props(['title', 'text' => null])
<x-section theme="dark" {{ $attributes->class('overflow-hidden') }}>
    <x-motif.horizon-arcs :count="2" class="absolute inset-x-0 bottom-0 h-[140%] w-full text-navy-700 opacity-70" />
    <x-container size="wide" class="relative flex flex-col gap-s-6 md:flex-row md:items-end md:justify-between">
        <div class="flex max-w-text flex-col gap-s-3">
            <x-heading :level="2">{{ $title }}</x-heading>
            @if ($text)
                <p class="text-lg text-ink-muted">{{ $text }}</p>
            @endif
        </div>
        <div class="actions" data-page-actions>{{ $slot }}</div>
    </x-container>
</x-section>
