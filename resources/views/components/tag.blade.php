{{-- Non-interactive outline label, e.g. a grade code (60/70) or a packing type. --}}
@props(['ltr' => false])
<span {{ $attributes->class('inline-flex h-6 items-center rounded-xs border border-border px-s-2 text-2xs font-medium text-ink-muted whitespace-nowrap') }} @if ($ltr) dir="ltr" @endif>{{ $slot }}</span>
