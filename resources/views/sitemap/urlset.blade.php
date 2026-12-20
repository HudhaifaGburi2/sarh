{!! '<'.'?xml version="1.0" encoding="UTF-8"?>' !!}
<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9" xmlns:xhtml="http://www.w3.org/1999/xhtml">
@foreach ($entries as $entry)
    <url>
        <loc>{{ $entry['urls'][$locale] }}</loc>
@if ($entry['lastmod'])
        <lastmod>{{ $entry['lastmod']->toAtomString() }}</lastmod>
@endif
@if (count($entry['urls']) > 1)
@foreach ($entry['urls'] as $code => $url)
        <xhtml:link rel="alternate" hreflang="{{ $code }}" href="{{ $url }}"/>
@endforeach
        <xhtml:link rel="alternate" hreflang="x-default" href="{{ $entry['urls'][\App\Support\Locales::SOURCE] }}"/>
@endif
    </url>
@endforeach
</urlset>
