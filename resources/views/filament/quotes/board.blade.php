{{--
    Admin: the quote board (QuoteBoard). Native drag and drop between columns; each card
    also has a status menu for keyboard and touch. Styles are scoped here: the admin uses
    Filament's compiled CSS, not the site's.
--}}
@php
    use App\Enums\QuoteStatus;
    use App\Filament\Resources\QuoteRequests\QuoteRequestResource;

    $tz = config('sarh.display_timezone');
    $statuses = collect(QuoteStatus::pipeline());
@endphp
<x-filament-panels::page>
    <style>
        .qb { display: grid; grid-auto-flow: column; grid-auto-columns: minmax(16rem, 1fr); gap: 1rem; position: relative; overflow-x: auto; padding-block-end: .5rem; }
        .qb-col { display: flex; flex-direction: column; gap: .75rem; min-height: 12rem; padding: .75rem; border-radius: .75rem; background: color-mix(in oklab, var(--gray-500) 8%, transparent); outline: 2px dashed transparent; outline-offset: -2px; transition: outline-color .15s; }
        .qb-col[data-over="true"] { outline-color: var(--primary-500); }
        .qb-head { display: flex; align-items: center; justify-content: space-between; gap: .5rem; }
        .qb-count { font-size: .75rem; color: var(--gray-500); font-variant-numeric: tabular-nums; }
        .qb-list { display: grid; gap: .5rem; margin: 0; padding: 0; list-style: none; }
        .qb-card { display: grid; gap: .25rem; padding: .75rem; border-radius: .5rem; background: white; color: var(--gray-950); box-shadow: 0 1px 2px color-mix(in oklab, var(--gray-950) 10%, transparent); cursor: grab; }
        .dark .qb-card { background: var(--gray-900); color: white; }
        .qb-card[data-dragging="true"] { opacity: .5; }
        .qb-ref { font-family: ui-monospace, monospace; font-size: .75rem; font-weight: 600; color: var(--primary-600); }
        .qb-meta { font-size: .75rem; color: var(--gray-500); }
        .qb-select { margin-block-start: .375rem; width: 100%; font-size: .75rem; border-radius: .375rem; border: 1px solid var(--gray-300); background: transparent; padding: .25rem .5rem; color: inherit; }
        .qb-empty { font-size: .75rem; color: var(--gray-500); text-align: center; padding-block: 1rem; }
        .qb-hidden { position: absolute; width: 1px; height: 1px; overflow: hidden; clip-path: inset(50%); white-space: nowrap; }
    </style>

    <p style="font-size: .875rem; color: var(--gray-500);">{{ __('quote.admin.board.hint') }} {{ __('quote.admin.board.closed_window') }}</p>

    <div class="qb" x-data="{ dragging: null, over: null }" data-quote-board>
        @foreach ($this->columns as $status => $quotes)
            @php $case = QuoteStatus::from($status); @endphp
            <section class="qb-col" data-status="{{ $status }}" aria-labelledby="qb-{{ $status }}"
                x-bind:data-over="over === '{{ $status }}'"
                x-on:dragover.prevent="over = '{{ $status }}'"
                x-on:dragleave="over === '{{ $status }}' && $event.currentTarget === $event.target && (over = null)"
                x-on:drop.prevent="over = null; dragging && $wire.move(dragging, '{{ $status }}'); dragging = null">
                <header class="qb-head">
                    <x-filament::badge :color="$case->getColor()" id="qb-{{ $status }}">{{ $case->getLabel() }}</x-filament::badge>
                    <span class="qb-count">{{ $quotes->count() }}</span>
                </header>
                <ol class="qb-list">
                    @forelse ($quotes as $quote)
                        <li class="qb-card" draggable="true" wire:key="qb-card-{{ $quote->id }}" data-quote-card="{{ $quote->id }}"
                            x-on:dragstart="dragging = {{ $quote->id }}; $event.dataTransfer.effectAllowed = 'move'"
                            x-on:dragend="dragging = null; over = null"
                            x-bind:data-dragging="dragging === {{ $quote->id }}">
                            <a class="qb-ref" href="{{ QuoteRequestResource::getUrl('view', ['record' => $quote]) }}"><bdi dir="ltr">{{ $quote->reference }}</bdi></a>
                            <span style="font-weight: 600; font-size: .875rem;">{{ $quote->company }}</span>
                            <span class="qb-meta"><bdi>{{ $quote->productName() ?: __('quote.admin.widgets.general') }}</bdi> · <bdi>{{ $quote->quantityLabel(app()->getLocale()) }}</bdi></span>
                            <span class="qb-meta">{{ $quote->countryName() }} · {{ $quote->created_at?->setTimezone($tz)->diffForHumans() }}@if ($quote->assignee) · {{ $quote->assignee->name }}@endif</span>
                            <label for="qb-move-{{ $quote->id }}" class="qb-hidden">{{ __('quote.admin.board.move') }} {{ $quote->reference }}</label>
                            <select id="qb-move-{{ $quote->id }}" class="qb-select" x-on:change="$wire.move({{ $quote->id }}, $event.target.value)">
                                @foreach ($statuses as $option)
                                    <option value="{{ $option->value }}" @selected($option === $case)>{{ $option->getLabel() }}</option>
                                @endforeach
                                <option value="{{ QuoteStatus::Spam->value }}">{{ QuoteStatus::Spam->getLabel() }}</option>
                            </select>
                        </li>
                    @empty
                        <li class="qb-empty">{{ __('quote.admin.board.empty') }}</li>
                    @endforelse
                </ol>
            </section>
        @endforeach
    </div>
</x-filament-panels::page>
