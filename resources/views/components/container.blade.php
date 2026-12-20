@props(['size' => 'default', 'as' => 'div'])
@php
    $max = ['default' => 'max-w-site', 'wide' => 'max-w-wide', 'text' => 'max-w-text'][$size] ?? 'max-w-site';
@endphp
<{{ $as }} {{ $attributes->class(['mx-auto w-full px-gutter', $max]) }}>{{ $slot }}</{{ $as }}>
