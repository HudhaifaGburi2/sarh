{{-- A spec sheet or MSDS PDF: what it is, its size and language, and a download link. --}}
@props(['media', 'label'])
@php
    $language = $media->getCustomProperty('language');
@endphp
<a href="{{ $media->getUrl() }}" download="{{ $media->file_name }}" data-track="spec_download" data-track-doc="{{ $media->collection_name }}"
    {{ $attributes->class('group/dl flex items-center gap-s-4 rounded-sm border border-border bg-surface p-s-4 transition-colors duration-(--dur-2) hover:border-navy-300') }}>
    <span class="inline-flex size-11 shrink-0 items-center justify-center rounded-xs bg-surface-alt text-ink">
        <x-icon name="file-text" :size="22" />
    </span>
    <span class="flex min-w-0 flex-1 flex-col gap-s-1">
        <span class="text-sm font-semibold">{{ $label }}</span>
        <span class="flex flex-wrap gap-x-s-3 text-xs text-ink-muted">
            <span dir="ltr">PDF</span>
            <bdi dir="ltr">{{ \Illuminate\Support\Number::fileSize((int) $media->size) }}</bdi>
            @if (is_string($language) && trans()->has('catalogue.grade.document_language.'.$language))
                <span>{{ __('catalogue.grade.document_language.'.$language) }}</span>
            @endif
        </span>
    </span>
    <x-icon name="download" :size="20" class="shrink-0 text-link" />
    <span class="sr-only">{{ __('catalogue.grade.download') }}</span>
</a>
