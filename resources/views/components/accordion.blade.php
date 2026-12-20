{{--
    FAQ-style list of x-accordion.item. With a name, only one item of the group is open at
    a time (native <details name>); give each accordion on a page its own name.
    Height animates in browsers that support ::details-content.
--}}
@props(['name' => null])
<div {{ $attributes->class('flex flex-col border-t border-border') }}>
    {{ $slot }}
</div>
