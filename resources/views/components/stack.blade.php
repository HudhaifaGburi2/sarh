@props(['gap' => 's-5'])
<div {{ $attributes->class(['flex flex-col', 'gap-'.$gap]) }}>{{ $slot }}</div>
