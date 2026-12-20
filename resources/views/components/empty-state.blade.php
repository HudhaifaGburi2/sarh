{{-- Nothing to show: says what happened and what to do next. The slot holds the actions. --}}
@props(['title' => null, 'text' => null, 'icon' => 'search-x'])
<div {{ $attributes->class('relative flex flex-col items-center gap-s-4 overflow-hidden rounded-lg border border-dashed border-border px-s-6 py-s-9 text-center') }}>
    <x-motif.horizon-arcs :count="3" class="pointer-events-none absolute inset-x-0 bottom-0 mx-auto h-28 w-80 text-border" />
    <span class="relative inline-flex size-14 items-center justify-center rounded-pill bg-surface-alt text-teal-600 in-[.theme-dark]:text-teal-300">
        <x-icon :name="$icon" :size="26" />
    </span>
    <h3 class="heading heading-sub relative text-h4">{{ $title ?? __('ui.empty.title') }}</h3>
    <p class="relative max-w-[42ch] text-ink-muted">{{ $text ?? __('ui.empty.text') }}</p>
    @if ($slot->isNotEmpty())
        <div class="relative mt-s-2 flex flex-wrap justify-center gap-s-3">{{ $slot }}</div>
    @endif
</div>
