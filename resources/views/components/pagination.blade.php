{{--
    Pagination for a LengthAwarePaginator: previous/next (arrows mirror in RTL), page
    numbers with gaps, and a summary line. Numbers stay LTR.
--}}
@props(['paginator'])
@if ($paginator->hasPages())
    @php
        $current = $paginator->currentPage();
        $last = $paginator->lastPage();
        $pages = collect([1, 2, $current - 1, $current, $current + 1, $last - 1, $last])
            ->filter(fn ($page) => $page >= 1 && $page <= $last)->unique()->sort()->values();
        $item = 'inline-flex size-11 items-center justify-center rounded-sm text-sm font-semibold transition-colors duration-(--dur-2)';
    @endphp
    <nav {{ $attributes->class('flex flex-col items-center gap-s-3 sm:flex-row sm:justify-between') }} aria-label="{{ __('ui.pagination.label') }}">
        <p class="text-xs text-ink-muted">{{ __('ui.pagination.summary', ['from' => $paginator->firstItem(), 'to' => $paginator->lastItem(), 'total' => $paginator->total()]) }}</p>
        <ul class="flex items-center gap-s-1">
            <li>
                @if ($paginator->onFirstPage())
                    <span class="{{ $item }} text-ink-subtle" aria-disabled="true"><x-icon name="chevron-left" :size="18" /><span class="sr-only">{{ __('ui.pagination.previous') }}</span></span>
                @else
                    <a href="{{ $paginator->previousPageUrl() }}" rel="prev" class="{{ $item }} hover:bg-surface-alt"><x-icon name="chevron-left" :size="18" /><span class="sr-only">{{ __('ui.pagination.previous') }}</span></a>
                @endif
            </li>
            @foreach ($pages as $index => $page)
                @if ($index > 0 && $page - $pages[$index - 1] > 1)
                    <li class="{{ $item }} text-ink-subtle max-sm:hidden" aria-hidden="true">…</li>
                @endif
                {{-- Small screens keep previous, the current page and next; the summary gives the rest. --}}
                <li @class(['max-sm:hidden' => $page !== $current])>
                    @if ($page === $current)
                        <span class="{{ $item }} bg-navy-900 text-sand-50 in-[.theme-dark]:bg-sand-50 in-[.theme-dark]:text-navy-900" aria-current="page"><span class="sr-only">{{ __('ui.pagination.page', ['page' => '']) }}</span><x-ltr>{{ $page }}</x-ltr></span>
                    @else
                        <a href="{{ $paginator->url($page) }}" class="{{ $item }} hover:bg-surface-alt"><span class="sr-only">{{ __('ui.pagination.page', ['page' => '']) }}</span><x-ltr>{{ $page }}</x-ltr></a>
                    @endif
                </li>
            @endforeach
            <li>
                @if ($paginator->hasMorePages())
                    <a href="{{ $paginator->nextPageUrl() }}" rel="next" class="{{ $item }} hover:bg-surface-alt"><x-icon name="chevron-right" :size="18" /><span class="sr-only">{{ __('ui.pagination.next') }}</span></a>
                @else
                    <span class="{{ $item }} text-ink-subtle" aria-disabled="true"><x-icon name="chevron-right" :size="18" /><span class="sr-only">{{ __('ui.pagination.next') }}</span></span>
                @endif
            </li>
        </ul>
    </nav>
@endif
