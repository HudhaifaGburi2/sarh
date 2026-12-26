{{-- The photos of the page in their order (ADR 0025): those of laboratory tests, or all the others. Hidden while there are none. --}}
@php
    $isLab = $block->get('show') === 'lab';
    $photos = $page->getMedia('gallery')->filter(fn ($photo) => $photo instanceof \App\Models\Media && ($photo->shotType() === \App\Enums\ShotType::Lab) === $isLab)->values();
@endphp
@if ($photos->isNotEmpty())
    <x-photo-rail :photos="$photos" :title="$block->text('title')" :lead="$block->text('lead')" :upright="$isLab" :theme="$isLab ? null : 'alt'" />
@endif
