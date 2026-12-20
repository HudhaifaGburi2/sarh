{{--
    Side sheet on a native <dialog>; a bottom sheet below the drawer breakpoint (53.75rem).
    side: start (default, the quote sheet rule: right in Arabic, left in English) | end.
    snap: on phones, open at 60% height, drag the header to 95% or down to close
    (resources/js/quote.js, sheetSnap). Open and close like x-modal.
--}}
@props(['name', 'title', 'side' => 'start', 'snap' => false])
<dialog x-data="dialog(@js($name))" x-on:open-dialog.window="open($event.detail)" x-on:close-dialog.window="close($event.detail)"
    x-on:click="$event.target.closest('[data-close]') && close()"
    aria-labelledby="{{ $name }}-title" data-side="{{ $side }}" @if ($snap) data-snap @endif
    {{ $attributes->class('ui-dialog ui-drawer') }}>
    <div @if ($snap) x-data="sheetSnap" @endif class="flex h-full max-h-[inherit] flex-col bg-surface text-ink shadow-3 max-md:rounded-t-lg">
        <div @if ($snap) x-on:pointerdown="start($event)" x-on:pointermove="move($event)" x-on:pointerup="end()" x-on:pointercancel="end()" class="max-[53.75rem]:cursor-grab max-[53.75rem]:touch-none" @endif>
            <span class="mx-auto mt-s-2 block h-1 w-10 rounded-pill bg-border min-[53.75rem]:hidden" aria-hidden="true"></span>
            <header class="flex items-center justify-between gap-s-4 border-b border-border px-s-6 py-s-4">
                <h2 id="{{ $name }}-title" class="heading heading-sub text-h4">{{ $title }}</h2>
                <button type="button" data-close class="-me-s-2 inline-flex size-11 shrink-0 items-center justify-center rounded-sm text-ink-muted hover:bg-surface-alt hover:text-ink">
                    <x-icon name="x" />
                    <span class="sr-only">{{ __('ui.close') }}</span>
                </button>
            </header>
        </div>
        <div class="flex-1 overflow-y-auto overscroll-contain px-s-6 py-s-5" data-lenis-prevent data-sheet-body>{{ $slot }}</div>
        @isset($footer)
            <footer class="flex flex-wrap gap-s-3 border-t border-border bg-surface-alt px-s-6 py-s-4 pb-[max(var(--s-4),env(safe-area-inset-bottom))]">{{ $footer }}</footer>
        @endisset
    </div>
</dialog>
