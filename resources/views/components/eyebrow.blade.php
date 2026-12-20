{{-- Latin eyebrows: caps, 12px, tracked. Arabic eyebrows: 14px medium, no tracking. Detected from the text. --}}
@props(['latin' => null])
@php
    $isLatin = $latin ?? ! preg_match('/\p{Arabic}/u', strip_tags((string) $slot));
@endphp
<span {{ $attributes->class(['eyebrow w-fit max-w-full', 'eyebrow-latin rtl:text-right' => $isLatin]) }} @if($isLatin) lang="en" dir="ltr" @endif>{{ $slot }}</span>
