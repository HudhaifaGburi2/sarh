{{-- The grade's chosen key specs as a compact table: label, then value and unit (LTR). --}}
@props(['specs', 'size' => 'sm'])
@if ($specs->isNotEmpty())
    <dl {{ $attributes->class(['flex flex-col divide-y divide-border', 'text-xs' => $size === 'sm', 'text-sm' => $size === 'md']) }}>
        @foreach ($specs as $spec)
            <div class="flex items-baseline justify-between gap-s-4 py-s-2">
                <x-localized as="dt" :text="$spec->definition->localized('label')->keepUnits()" class="text-ink-muted" />
                <dd class="shrink-0 font-semibold text-ink">
                    @if ($spec->hasText())
                        <x-localized :text="$spec->localized('value_text')" />
                    @else
                        <bdi dir="ltr">{{ $spec->displayWithUnit() }}</bdi>
                    @endif
                </dd>
            </div>
        @endforeach
    </dl>
@endif
