@php
    $items = collect($block->items('items'))->reject(fn ($item) => $item->text('question')->isEmpty())->values();
@endphp
@if ($items->isNotEmpty())
    <x-section theme="alt">
        <x-container class="grid gap-s-7 lg:grid-cols-[minmax(0,4fr)_minmax(0,8fr)]">
            <x-localized :text="$block->text('title')->isEmpty() ? new \App\Support\LocalizedText(__('pages.faq.title'), app()->getLocale()) : $block->text('title')" as="h2" class="heading text-h2" />
            <x-accordion name="faq-{{ $position }}">
                @foreach ($items as $item)
                    <x-accordion.item :title="$item->text('question')->text">
                        <x-localized :text="$item->text('answer')" as="p" />
                    </x-accordion.item>
                @endforeach
            </x-accordion>
        </x-container>
    </x-section>
@endif
