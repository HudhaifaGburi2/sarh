{{-- Every photo in the Photos tab of the page, in its order (ADR 0025). Hidden while there are none. --}}
@php $photos = $page->getMedia('gallery')->filter(fn ($photo) => $photo instanceof \App\Models\Media)->values(); @endphp
@if ($photos->isNotEmpty())
    <x-photo-rail :photos="$photos" :title="$block->text('title')" :lead="$block->text('lead')" />
@endif
