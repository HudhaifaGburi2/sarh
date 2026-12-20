{{--
    The base band: navy, ending teal on the physical right with an amber step,
    proportioned like the letterhead (teal 62mm and amber 10mm of 210mm). It does
    not flip in English: the band is part of the mark's geometry, not text direction.
--}}
@props(['height' => 8])
<div {{ $attributes->class('relative w-full bg-navy-900') }} style="height: {{ (int) $height }}px" aria-hidden="true">
    <span class="absolute inset-y-0 right-0 w-[29.5%] bg-teal-600"></span>
    <span class="absolute inset-y-0 right-[29.5%] w-[4.8%] bg-amber-500"></span>
</div>
