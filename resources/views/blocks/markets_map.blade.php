@php $markets = \App\Models\Market::query()->active()->ordered()->get(); @endphp
@if ($markets->isNotEmpty())
    <x-markets-map :markets="$markets" :title="$block->text('title')" :lead="$block->text('lead')" />
@endif
