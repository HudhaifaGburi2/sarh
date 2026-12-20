@php
    $items = collect($block->items('items'))
        ->map(fn ($item) => [$item->text('title'), $item->text('text')])
        ->reject(fn (array $item) => $item[0]->isEmpty())
        ->values()->all();
@endphp
@if ($items !== [])
    <x-feature-list :eyebrow="$block->text('eyebrow')" :title="$block->text('title')" :items="$items" />
@endif
