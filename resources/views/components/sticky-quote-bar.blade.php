{{--
    Grade page, phones and tablets: a bar pinned to the bottom with the grade and the amber
    "Request quotation" button. It slides away while scrolling down and returns on the
    way up, and hides while a dialog is open.
--}}
@props(['product', 'href'])
<div x-data="stickyBar" x-on:scroll.window.passive="onScroll()" data-hidden="false" x-bind:data-hidden="hidden ? 'true' : 'false'" data-sticky-quote
    {{ $attributes->class([
        'theme-dark fixed inset-x-0 bottom-0 z-(--z-sticky) border-t border-navy-700 bg-navy-900 text-ink lg:hidden',
        'pb-[env(safe-area-inset-bottom)] transition-transform duration-(--dur-3) ease-out data-[hidden=true]:translate-y-full',
        '[html:has(dialog[open])_&]:translate-y-full',
    ]) }}>
    <x-container class="flex h-18 items-center justify-between gap-s-4">
        <span class="flex min-w-0 flex-col items-start">
            @if ($product->grade_code)
                <bdi dir="ltr" class="text-md leading-tight font-semibold">{{ $product->grade_code }}</bdi>
            @endif
            <x-localized :text="$product->localized('name')" class="truncate text-xs text-ink-muted" />
        </span>
        <x-button :href="$href" size="md" data-track="quote_open" class="shrink-0">{{ __('catalogue.grade.request_quote') }}</x-button>
    </x-container>
</div>
