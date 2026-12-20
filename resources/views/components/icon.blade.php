{{-- Inline sprite icon (resources/views/partials/icon-sprite.blade.php). Directional icons mirror in RTL. --}}
@props(['name', 'size' => 20, 'label' => null])
@php
    $directional = in_array($name, ['arrow-right', 'chevron-left', 'chevron-right', 'log-in'], true);
@endphp
<svg {{ $attributes->class(['shrink-0', 'rtl:-scale-x-100' => $directional]) }} width="{{ $size }}" height="{{ $size }}" @if($label) role="img" aria-label="{{ $label }}" @else aria-hidden="true" focusable="false" @endif><use href="#i-{{ $name }}"></use></svg>
