<?php

namespace App\Http\Controllers;

use App\Support\Locales;
use App\Support\Sitemap;
use Illuminate\Http\Response;

/** /sitemap.xml (an index of one sitemap per language), /sitemap-{locale}.xml and /robots.txt. */
class SitemapController
{
    public function index(): Response
    {
        return response()
            ->view('sitemap.index', ['locales' => Locales::codes()])
            ->header('Content-Type', 'application/xml; charset=UTF-8');
    }

    public function locale(string $locale): Response
    {
        abort_unless(in_array($locale, Locales::codes(), true), 404);

        $entries = array_values(array_filter(Sitemap::entries(), fn (array $entry): bool => isset($entry['urls'][$locale])));

        return response()
            ->view('sitemap.urlset', ['locale' => $locale, 'entries' => $entries])
            ->header('Content-Type', 'application/xml; charset=UTF-8');
    }

    /** The live site lets crawlers in, except the admin; staging and local keep them out (sarh.indexable). */
    public function robots(): Response
    {
        $lines = config('sarh.indexable')
            ? ['User-agent: *', 'Disallow: /admin', 'Disallow: /driver', 'Disallow: /api/', 'Disallow: /*/_components', '', 'Sitemap: '.url('sitemap.xml')]
            : ['User-agent: *', 'Disallow: /'];

        return response(implode("\n", $lines)."\n")->header('Content-Type', 'text/plain; charset=UTF-8');
    }
}
