{{--
    Component library: renders the slot twice, on the light and the dark theme.
    single: light only. bare: no panel at all (the page loops over themes itself, so ids stay unique).
--}}
@props(['title', 'note' => null, 'single' => false, 'bare' => false])
<section class="flex flex-col gap-s-4 border-t border-border pt-s-6">
    <div class="flex flex-col gap-s-1">
        <h3 class="text-lg font-semibold">{{ $title }}</h3>
        @if ($note)
            <p dir="auto" class="text-xs text-ink-muted">{{ $note }}</p>
        @endif
    </div>
    @if ($bare)
        {{ $slot }}
    @else
        <div @class(['grid gap-s-4', 'lg:grid-cols-2' => ! $single])>
            <div class="min-w-0 rounded-md border border-border bg-bg p-s-6">{{ $slot }}</div>
            @unless ($single)
                <div class="theme-dark min-w-0 rounded-md bg-navy-900 p-s-6 text-ink">{{ $slot }}</div>
            @endunless
        </div>
    @endif
</section>
