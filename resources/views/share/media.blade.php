{{-- What link-preview bots see at /m/{hash} (MediaShareController). People get a redirect. --}}
<!DOCTYPE html>
<html lang="{{ $locale }}" dir="{{ \App\Support\Locales::dir($locale) }}">
<head>
    <meta charset="utf-8">
    <title>{{ $title }}</title>
    <meta name="robots" content="noindex">
    <link rel="canonical" href="{{ $pageUrl }}">
    @if ($description)
        <meta name="description" content="{{ $description }}">
        <meta property="og:description" content="{{ $description }}">
    @endif
    <meta property="og:type" content="website">
    <meta property="og:site_name" content="{{ config('sarh.short_name.'.$locale) }}">
    <meta property="og:title" content="{{ $title }}">
    <meta property="og:url" content="{{ url()->current() }}">
    <meta property="og:locale" content="{{ $locale === 'ar' ? 'ar_IQ' : 'en_US' }}">
    <meta property="og:image" content="{{ $image }}">
    <meta property="og:image:width" content="{{ $imageSize[0] }}">
    <meta property="og:image:height" content="{{ $imageSize[1] }}">
    <meta property="og:image:alt" content="{{ $alt }}">
    <meta name="twitter:card" content="summary_large_image">
</head>
<body>
    <p><a href="{{ $pageUrl }}">{{ $title }}</a></p>
    <p><img src="{{ $image }}" alt="{{ $alt }}" width="{{ $imageSize[0] }}" height="{{ $imageSize[1] }}"></p>
</body>
</html>
