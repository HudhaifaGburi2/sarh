<div class="flex flex-col gap-s-7">
    <x-filter-bar :facets="$facets" :count="$grades->count()" :filtered="$filtered" />

    @if ($grades->isEmpty())
        <x-empty-state :title="$total === 0 ? __('catalogue.index.empty') : __('catalogue.filter.empty_title')"
            :text="$total === 0 ? null : __('catalogue.filter.empty_text')">
            @if ($total > 0)
                <x-button type="button" variant="secondary" wire:click="clear">{{ __('catalogue.filter.clear') }}</x-button>
            @endif
        </x-empty-state>
    @else
        <ul class="grid gap-s-6 sm:grid-cols-2 xl:grid-cols-3" wire:loading.class="opacity-60" data-grade-grid>
            @foreach ($grades as $grade)
                <li wire:key="grade-{{ $grade->getKey() }}" class="flex">
                    <x-grade-card :product="$grade" class="w-full" />
                </li>
            @endforeach
        </ul>
    @endif
</div>
