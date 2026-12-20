{{--
    Packing tiles: icon, name and a short line. Display only here; the quote form (step 5)
    makes them selectable through x-radio-tiles. compact: icons with names, no descriptions.
--}}
@props(['types', 'compact' => false])
@if ($types->isNotEmpty())
    <ul {{ $attributes->class(['grid gap-s-3', 'sm:grid-cols-2' => ! $compact, 'grid-cols-2' => $compact]) }}>
        @foreach ($types as $type)
            <li class="flex items-start gap-s-3 rounded-sm border border-border bg-surface p-s-3">
                <span class="inline-flex size-10 shrink-0 items-center justify-center rounded-xs bg-surface-alt text-ink">
                    <x-icon :name="$type->icon ?: 'package'" :size="22" />
                </span>
                <span class="flex min-w-0 flex-col gap-s-1">
                    <x-localized :text="$type->localized('name')->keepUnits()" class="text-sm font-semibold" />
                    @unless ($compact)
                        <x-localized :text="$type->localized('description')" class="text-xs text-ink-muted" />
                    @endunless
                </span>
            </li>
        @endforeach
    </ul>
@endif
