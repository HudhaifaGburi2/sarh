{{-- One question and answer inside x-accordion. --}}
@aware(['name' => null])
@props(['title', 'open' => false])
<details @if ($name) name="{{ $name }}" @endif @if ($open) open @endif {{ $attributes->class('accordion-item group/acc border-b border-border') }}>
    <summary class="flex min-h-14 cursor-pointer items-center justify-between gap-s-4 py-s-4 text-md font-semibold hover:text-link">
        <span>{{ $title }}</span>
        <span class="inline-flex size-8 shrink-0 items-center justify-center rounded-pill border border-border transition-transform duration-(--dur-3) ease-out group-open/acc:rotate-45">
            <x-icon name="plus" :size="16" />
        </span>
    </summary>
    <div class="max-w-text pb-s-5 text-ink-muted">{{ $slot }}</div>
</details>
