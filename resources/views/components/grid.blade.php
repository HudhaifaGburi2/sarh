{{-- Responsive grid: 1 column on phones, $cols from md up. --}}
@props(['cols' => 3, 'gap' => 's-6'])
@php
    $colClass = [2 => 'md:grid-cols-2', 3 => 'md:grid-cols-2 lg:grid-cols-3', 4 => 'sm:grid-cols-2 lg:grid-cols-4'][$cols] ?? 'md:grid-cols-3';
@endphp
<div {{ $attributes->class(['grid grid-cols-1', $colClass, 'gap-'.$gap]) }}>{{ $slot }}</div>
