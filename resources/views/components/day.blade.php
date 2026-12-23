{{-- A day, or a day and a time, as people here say it: in the office's time, months as in Iraq. --}}
@props(['at', 'time' => false, 'year' => false])
@php
    $at = $at->copy()->timezone(config('sarh.display_timezone'))->locale(app()->getLocale() === 'ar' ? 'ar_IQ' : 'en');
@endphp
<time datetime="{{ $time ? $at->toIso8601String() : $at->toDateString() }}" {{ $attributes }}>{{ $at->translatedFormat('j F'.($year ? ' Y' : '')) }}@if ($time) <bdi dir="ltr" class="whitespace-nowrap">{{ $at->format('H:i') }}</bdi>@endif</time>
