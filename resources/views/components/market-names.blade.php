{{--
    The names of a grade in its markets, each with its standard: 60/70 (ASTM D946), VG 30 (IS 73). They look like the
    choices of the product's card, but only inform. Written by staff on the card (Categories), and empty without them.
--}}
@props(['product'])
@php $names = $product->marketNames(); @endphp
@if ($names->isNotEmpty())
    <ul {{ $attributes->class('grid grid-cols-2 gap-s-2') }} aria-label="{{ __('catalogue.grade.names') }}" data-market-names>
        @foreach ($names as $name)
            <li class="flex flex-col rounded-sm border border-border px-s-3 py-s-2">
                <x-localized :text="$name->name->keepUnits()" class="text-sm leading-snug font-semibold" />
                <span class="text-xs text-ink-muted"><bdi>{{ $name->note }}</bdi></span>
            </li>
        @endforeach
    </ul>
@endif
