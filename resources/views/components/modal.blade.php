{{--
    Modal dialog on a native <dialog>: focus trap, Esc, inert page and focus return come
    from the browser. Open: $dispatch('open-dialog', 'name'). Close: Esc, the close
    button, the backdrop, any [data-close] element or $dispatch('close-dialog', 'name').
--}}
@props(['name', 'title', 'description' => null])
<dialog x-data="dialog(@js($name))" x-on:open-dialog.window="open($event.detail)" x-on:close-dialog.window="close($event.detail)"
    x-on:click="$event.target.closest('[data-close]') && close()"
    aria-labelledby="{{ $name }}-title" @if ($description) aria-describedby="{{ $name }}-description" @endif
    {{ $attributes->class('ui-dialog ui-modal') }}>
    <div class="flex max-h-[85dvh] flex-col overflow-hidden rounded-lg bg-surface text-ink shadow-3">
        <header class="flex items-start justify-between gap-s-4 border-b border-border px-s-6 pt-s-6 pb-s-4">
            <div class="flex flex-col gap-s-1">
                <h2 id="{{ $name }}-title" class="heading heading-sub text-h4">{{ $title }}</h2>
                @if ($description)
                    <p id="{{ $name }}-description" class="text-sm text-ink-muted">{{ $description }}</p>
                @endif
            </div>
            <button type="button" data-close class="-me-s-2 -mt-s-1 inline-flex size-11 shrink-0 items-center justify-center rounded-sm text-ink-muted hover:bg-surface-alt hover:text-ink">
                <x-icon name="x" />
                <span class="sr-only">{{ __('ui.close') }}</span>
            </button>
        </header>
        <div class="overflow-y-auto px-s-6 py-s-5" data-lenis-prevent>{{ $slot }}</div>
        @isset($footer)
            <footer class="flex flex-wrap justify-end gap-s-3 border-t border-border bg-surface-alt px-s-6 py-s-4">{{ $footer }}</footer>
        @endisset
    </div>
</dialog>
