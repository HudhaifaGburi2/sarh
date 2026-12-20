{{-- Staff-only strip on a draft page: it is not public yet, and where to publish it. --}}
@props(['editUrl', 'text' => null])
<div role="status" data-preview-banner {{ $attributes->class('border-b border-accent bg-accent/15 text-ink') }}>
    <x-container size="wide" class="flex flex-wrap items-center justify-between gap-s-3 py-s-3 text-sm">
        <p class="flex items-center gap-s-2 font-semibold">
            <x-icon name="triangle-alert" :size="18" />
            {{ $text ?? __('catalogue.grade.draft') }}
        </p>
        <a href="{{ $editUrl }}" class="font-semibold underline underline-offset-4">{{ __('ui.edit_in_admin') }}</a>
    </x-container>
</div>
