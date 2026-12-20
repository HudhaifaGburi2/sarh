@php $panels = \App\Pages\Showcase::panels(); @endphp
@if ($panels !== [])
    <x-product-showcase :panels="$panels" :title="$block->text('title')" :lead="$block->text('lead')" />
@endif
