{{-- One panel of x-tabs. --}}
@aware(['id' => null, 'active' => null, 'tabs' => []])
@props(['name'])
@php
    $tabsId = $id;
    $isActive = (string) $name === (string) ($active ?? array_key_first($tabs));
@endphp
<div role="tabpanel" id="{{ $tabsId }}-panel-{{ $name }}" aria-labelledby="{{ $tabsId }}-tab-{{ $name }}" tabindex="0"
    @unless ($isActive) hidden @endunless
    x-bind:hidden="active !== @js((string) $name)"
    {{ $attributes->class('focus-visible:outline-offset-4') }}>
    {{ $slot }}
</div>
