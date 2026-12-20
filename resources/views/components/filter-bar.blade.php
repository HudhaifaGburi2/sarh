{{--
    Filter bar for the grade grid (inside the CategoryGrades Livewire component): chip
    groups for standard, packing and origin, the sort, and the result count. Each change
    updates the query string; the page does not reload. facets: [facet => chips].
--}}
@props(['facets', 'count', 'filtered' => false])
<div {{ $attributes->class('flex flex-col gap-s-5') }} data-filter-bar>
    @if ($facets !== [])
        <div class="flex flex-col gap-s-4" role="group" aria-label="{{ __('catalogue.filter.label') }}">
            @foreach ($facets as $facet => $chips)
                <div class="flex flex-col gap-s-2 md:flex-row md:items-center md:gap-s-4">
                    <p class="w-24 shrink-0 text-xs font-semibold text-ink-muted" id="facet-{{ $facet }}">{{ __('catalogue.filter.'.$facet) }}</p>
                    <ul class="flex flex-wrap gap-s-2" aria-labelledby="facet-{{ $facet }}">
                        @foreach ($chips as $chip)
                            <li>
                                <x-chip :pressed="$chip['active']" :count="$chip['count']"
                                    wire:click="toggle('{{ $facet }}', '{{ $chip['key'] }}')"
                                    data-facet="{{ $facet }}" data-value="{{ $chip['key'] }}"
                                    :disabled="$chip['count'] === 0 && ! $chip['active']">
                                    @if ($chip['ltr'])
                                        <bdi dir="ltr">{{ $chip['label'] }}</bdi>
                                    @else
                                        {{ $chip['label'] }}
                                    @endif
                                </x-chip>
                            </li>
                        @endforeach
                    </ul>
                </div>
            @endforeach
        </div>
    @endif

    <div class="flex flex-wrap items-center justify-between gap-s-4 border-y border-border py-s-3">
        <div class="flex items-center gap-s-4">
            <p class="text-sm font-semibold" aria-live="polite" data-result-count>{{ trans_choice('catalogue.filter.results', $count, ['count' => $count]) }}</p>
            @if ($filtered)
                <button type="button" wire:click="clear" class="text-sm font-semibold text-link underline underline-offset-4 hover:decoration-2">{{ __('catalogue.filter.clear') }}</button>
            @endif
        </div>
        <label class="flex items-center gap-s-3 text-sm">
            <span class="text-ink-muted">{{ __('catalogue.filter.sort') }}</span>
            <span class="relative">
                <select wire:model.live="sort" class="control h-11 min-w-48 pe-s-9" data-sort>
                    @foreach (\App\Livewire\CategoryGrades::SORTS as $option)
                        <option value="{{ $option }}">{{ __('catalogue.filter.sort_'.$option) }}</option>
                    @endforeach
                </select>
                <x-icon name="chevron-down" :size="18" class="pointer-events-none absolute end-s-3 top-1/2 -translate-y-1/2 text-ink-muted" />
            </span>
        </label>
    </div>
</div>
