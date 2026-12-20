{{-- theme: light | alt | dark | deep | product · padding: default | tight | none. Two sections of the same theme in a row share one gap (app.css). --}}
@props(['theme' => 'light', 'padding' => 'default', 'as' => 'section', 'product' => null])
@php
    $themes = [
        'light' => 'bg-bg text-ink',
        'alt' => 'bg-bg-alt text-ink',
        'dark' => 'theme-dark bg-navy-900 text-ink',
        'deep' => 'theme-dark bg-navy-950 text-ink',
        'product' => 'bg-product text-product-ink',
    ];
    $paddings = ['default' => 'py-section', 'tight' => 'py-s-8', 'none' => ''];
@endphp
<{{ $as }} {{ $attributes->class(['relative', $themes[$theme] ?? $themes['light'], $paddings[$padding] ?? '']) }} data-section="{{ $theme }}" @if($product) data-product="{{ $product }}" @endif>
    {{ $slot }}
</{{ $as }}>
