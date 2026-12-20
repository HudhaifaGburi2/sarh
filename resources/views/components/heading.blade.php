{{-- Kufi (800 for levels 1–2, 700 for 3–4) in Arabic; Plex SemiBold in English. --}}
@props(['level' => 2, 'as' => null, 'display' => false])
@php
    $level = (int) $level;
    $tag = $as ?? 'h'.min(max($level, 1), 4);
    $size = $display ? 'text-display' : ([1 => 'text-h1', 2 => 'text-h2', 3 => 'text-h3', 4 => 'text-h4'][$level] ?? 'text-h2');
@endphp
<{{ $tag }} {{ $attributes->class(['heading', 'heading-sub' => $level >= 3 && ! $display, $size]) }}>{{ $slot }}</{{ $tag }}>
