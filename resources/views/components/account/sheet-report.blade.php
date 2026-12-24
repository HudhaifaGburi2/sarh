{{-- What became of each row of an Excel file. Rows that were left empty are not worth a line. --}}
@props(['sheet'])
@php
    $variants = ['confirmed' => 'success', 'needs_review' => 'warning', 'refused' => 'danger', 'unchanged' => 'neutral'];
    $rows = array_filter($sheet->rows ?? [], fn (array $row): bool => $row['result'] !== 'empty');
    $why = fn (string $key): string => trans()->has("certificates.{$key}") ? __("certificates.{$key}") : $key;
@endphp
<ul {{ $attributes->class('flex flex-col') }} data-report>
    @forelse ($rows as $row)
        <li class="flex flex-wrap items-start justify-between gap-s-3 border-t border-border py-s-3" data-line="{{ $row['row'] }}" data-result="{{ $row['result'] }}">
            <span class="flex flex-col gap-0.5">
                <span class="text-sm">{{ __('certificates.sheet.line') }} {{ $row['row'] }}@if ($row['number']) · <bdi dir="ltr" class="font-semibold">{{ $row['number'] }}</bdi>@endif</span>
                @if ($row['why'] !== [])<span class="text-xs text-ink-muted">{{ implode(' ', array_map($why, $row['why'])) }}</span>@endif
            </span>
            <x-badge :variant="$variants[$row['result']]">{{ __('certificates.sheet.result.'.$row['result']) }}</x-badge>
        </li>
    @empty
        <li class="border-t border-border py-s-3 text-sm" data-nothing>{{ __('certificates.sheet.nothing') }}</li>
    @endforelse
</ul>
