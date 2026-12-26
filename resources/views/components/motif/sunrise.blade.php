{{--
    The landscape of the mark, wide, for the hero on phones and tablets: the sun rises once behind the two peaks
    (.sunrise in app.css; it simply stands there under reduced motion), and the two rivers meet at the bottom edge.
--}}
<svg {{ $attributes->class('sunrise pointer-events-none') }} viewBox="0 0 760 330" fill="none" aria-hidden="true" focusable="false">
    <path d="M60 330A320 290 0 0 1 700 330" class="stroke-navy-700" stroke-width="2"></path>
    <path d="M160 330A220 210 0 0 1 600 330" class="stroke-navy-700" stroke-width="2"></path>
    {{-- Nothing of the sun shows under the horizon while it rises. --}}
    <clipPath id="sunrise-sky"><rect width="760" height="264"></rect></clipPath>
    <g clip-path="url(#sunrise-sky)"><circle cx="398" cy="104" r="84" class="sunrise-sun fill-amber-500"></circle></g>
    <path d="M36 266L272 62L398 120L524 40L752 266Z" class="fill-navy-950"></path>
    <rect x="0" y="262" width="760" height="6" class="fill-sand-50"></rect>
    <path d="M0 296C200 294 300 302 380 330" class="stroke-teal-300" stroke-width="4"></path>
    <path d="M760 296C560 294 460 302 380 330" class="stroke-teal-300" stroke-width="4"></path>
</svg>
