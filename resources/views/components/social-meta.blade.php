{{-- Open Graph and Twitter card tags for link previews (WhatsApp, LinkedIn, X). Put it
     in the layout's head slot. image: an absolute URL, ideally the 1200 × 630 og rendition. --}}
@props(['title', 'description' => null, 'image' => null, 'type' => 'website'])
<meta property="og:type" content="{{ $type }}">
<meta property="og:site_name" content="{{ config('sarh.short_name.'.app()->getLocale()) }}">
<meta property="og:title" content="{{ $title }}">
@if ($description)
    <meta property="og:description" content="{{ $description }}">
@endif
<meta property="og:url" content="{{ url()->current() }}">
<meta property="og:locale" content="{{ app()->getLocale() === 'ar' ? 'ar_IQ' : 'en_US' }}">
<meta property="og:locale:alternate" content="{{ app()->getLocale() === 'ar' ? 'en_US' : 'ar_IQ' }}">
@if ($image)
    <meta property="og:image" content="{{ $image }}">
    <meta property="og:image:width" content="1200">
    <meta property="og:image:height" content="630">
    <meta name="twitter:card" content="summary_large_image">
@else
    <meta name="twitter:card" content="summary">
@endif
