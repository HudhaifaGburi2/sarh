<?php

use App\Models\Page;
use App\Models\Product;
use App\Models\ProductCategory;
use Illuminate\Support\Facades\Process;

/** The JSON-LD objects in a page, by @type. */
function jsonLd(string $html): array
{
    preg_match_all('#<script type="application/ld\+json">(.*?)</script>#s', $html, $matches);

    return collect($matches[1])->map(fn (string $json) => json_decode($json, true, flags: JSON_THROW_ON_ERROR))
        ->keyBy('@type')->all();
}

/** The page's <link rel="alternate" hreflang> targets, by language. */
function hreflangs(string $html): array
{
    preg_match_all('#<link rel="alternate" hreflang="([a-z-]+)" href="([^"]+)">#', $html, $matches);

    return array_combine($matches[1], $matches[2]);
}

it('gives every page a canonical address, its other language and a share card', function (string $locale) {
    $this->refreshApplicationWithLocale($locale);
    demoCatalogue();

    $html = $this->get("/{$locale}/about")->assertOk()->getContent();

    expect($html)->toContain('<link rel="canonical" href="'.url("{$locale}/about").'">')
        ->and(hreflangs($html))->toBe(['ar' => url('ar/about'), 'en' => url('en/about'), 'x-default' => url('ar/about')])
        // No photo of its own: the branded card in the page's language.
        ->and($html)->toContain('<meta property="og:image" content="'.asset("images/og/default-{$locale}.png").'">')
        ->and($html)->toContain('<meta name="twitter:card" content="summary_large_image">')
        ->and($html)->toContain('<meta property="og:locale:alternate" content="'.($locale === 'ar' ? 'en_US' : 'ar_IQ').'">');

    $organization = jsonLd($html)['Organization'];
    expect($organization['legalName'])->toBe(config("sarh.legal_name.{$locale}"))
        ->and($organization['logo'])->toBe(asset('icon-512.png'))
        ->and($organization['url'])->toBe(url($locale));
})->with(['ar', 'en']);

it('describes each grade as a Product with its specs, in a breadcrumb trail', function () {
    $this->refreshApplicationWithLocale('en');
    demoCatalogue(photos: true);

    $html = $this->get('/en/products/bitumen/60-70')->assertOk()->getContent();
    $data = jsonLd($html);
    $product = $data['Product'];
    $properties = collect($product['additionalProperty'])->keyBy('name');

    expect($product['name'])->toBe('Bitumen 60/70')
        ->and($product['brand'])->toBe(['@type' => 'Brand', 'name' => 'Sarh Al-Ofuq'])
        ->and($product['category'])->toBe('Bitumen')
        ->and($product['url'])->toBe(url('en/products/bitumen/60-70'))
        ->and($product['image'])->toHaveCount(2)
        ->and($product)->not->toHaveKey('offers')
        ->and($properties['Standard']['value'])->toBe('ASTM D946 / EN 12591')
        ->and($properties['Penetration at 25 °C'])->toMatchArray(['minValue' => 60, 'maxValue' => 70, 'unitText' => '0.1 mm', 'measurementTechnique' => 'ASTM D5'])
        ->and($html)->toContain('<meta property="og:type" content="product">');

    expect(collect($data['BreadcrumbList']['itemListElement'])->pluck('name')->all())->toBe(['Home', 'Products', 'Bitumen', 'Bitumen 60/70']);
});

it('keeps a closing script tag in the content from ending the JSON-LD', function () {
    $this->refreshApplicationWithLocale('en');
    $grade = demoCatalogue();
    $grade->setTranslation('name', 'en', 'Bitumen </script><script>alert(1)</script>')->save();

    $html = $this->get('/en/products/bitumen/60-70')->assertOk()->getContent();

    expect($html)->not->toContain('</script><script>alert(1)')
        ->and(jsonLd($html)['Product']['name'])->toBe('Bitumen </script><script>alert(1)</script>');
});

it('shows the office as a LocalBusiness on the contact page only', function () {
    $this->refreshApplicationWithLocale('ar');
    demoCatalogue();

    $business = jsonLd($this->get('/ar/contact')->assertOk()->getContent())['LocalBusiness'];

    expect($business['geo'])->toMatchArray(['@type' => 'GeoCoordinates', 'latitude' => 33.3152, 'longitude' => 44.3661])
        ->and($business['parentOrganization'])->toBe(['@id' => url('/').'/#organization'])
        ->and(jsonLd($this->get('/ar/about')->getContent()))->not->toHaveKey('LocalBusiness');
});

it('lists a grade not yet in English in the Arabic sitemap only', function () {
    $this->refreshApplicationWithLocale('ar');
    $grade = demoCatalogue();
    $grade->forgetTranslation('summary', 'en')->save();

    expect(hreflangs($this->get('/ar/products/bitumen/60-70')->getContent()))->toBe([]);

    $this->get('/sitemap-ar.xml')->assertOk()->assertSee(url('ar/products/bitumen/60-70'), false);
    $this->get('/sitemap-en.xml')->assertOk()->assertDontSee(url('en/products/bitumen/60-70'), false);
});

it('publishes a sitemap per language with the alternates and nothing unpublished', function () {
    $this->refreshApplicationWithLocale('ar');
    demoCatalogue();
    Product::query()->where('slug', '80-100')->update(['is_published' => false]);
    ProductCategory::query()->where('slug', 'energy')->update(['is_published' => false]);
    Page::query()->where('slug', 'markets')->update(['is_published' => false]);

    $this->get('/sitemap.xml')->assertOk()
        ->assertHeader('Content-Type', 'application/xml; charset=UTF-8')
        ->assertSee('<loc>'.url('sitemap-ar.xml').'</loc>', false)
        ->assertSee('<loc>'.url('sitemap-en.xml').'</loc>', false);

    $xml = simplexml_load_string($this->get('/sitemap-en.xml')->assertOk()->getContent());
    $locs = collect(iterator_to_array($xml->url, false))->map(fn ($url) => (string) $url->loc);

    expect($locs)->toContain(url('en'), url('en/about'), url('en/products'), url('en/products/bitumen'), url('en/products/bitumen/60-70'), url('en/legal/privacy'))
        ->not->toContain(url('en/markets'), url('en/products/energy'), url('en/products/bitumen/80-100'))
        ->and($locs->duplicates())->toBeEmpty();

    $about = collect(iterator_to_array($xml->url, false))->first(fn ($url) => (string) $url->loc === url('en/about'));
    $links = collect(iterator_to_array($about->children('xhtml', true)->link, false))->mapWithKeys(fn ($link) => [(string) $link->attributes()->hreflang => (string) $link->attributes()->href]);
    expect($links->all())->toBe(['ar' => url('ar/about'), 'en' => url('en/about'), 'x-default' => url('ar/about')])
        ->and((string) $about->lastmod)->not->toBe('');

    $this->get('/sitemap-fr.xml')->assertNotFound();
});

it('keeps crawlers out unless the site is marked indexable', function () {
    $this->refreshApplicationWithLocale('ar');
    demoCatalogue();

    config(['sarh.indexable' => false]);
    $this->get('/robots.txt')->assertOk()->assertHeader('Content-Type', 'text/plain; charset=UTF-8')
        ->assertSeeText("User-agent: *\nDisallow: /", false)->assertDontSee('Sitemap:');
    $this->get('/ar')->assertSee('<meta name="robots" content="noindex, nofollow">', false);

    config(['sarh.indexable' => true]);
    $robots = $this->get('/robots.txt')->getContent();
    expect($robots)->toContain('Disallow: /admin')->toContain('Sitemap: '.url('sitemap.xml'))->not->toContain("Disallow: /\n");
    $this->get('/ar')->assertDontSee('name="robots"', false);
    // A preview stays out of the index even then.
    $this->get('/ar/quote')->assertSee('<meta name="robots" content="noindex, follow">', false);
});

it('switches language without carrying campaign tags into the link', function () {
    $this->refreshApplicationWithLocale('en');
    demoCatalogue();

    $this->get('/en/products/bitumen?utm_source=linkedin&utm_campaign=launch&type=paving')->assertOk()
        ->assertSee('href="'.url('ar/products/bitumen').'?type=paving" hreflang="ar"', false)
        ->assertDontSee('ar/products/bitumen?utm_source', false);
});

it('opens the site to search engines and caches pages in production unless told otherwise', function (string|false $value, string $env, bool $on) {
    // A fresh process: env() reads the real environment once, when the config is built.
    $read = fn (string $variable, string $config, string $key) => Process::path(base_path())
        ->env([$variable => $value, 'APP_ENV' => $env])
        ->run(['php', '-r', "require 'vendor/autoload.php'; echo json_encode((require 'config/{$config}.php')['{$key}']);"])
        ->throw()
        ->output();

    expect($read('SARH_INDEXABLE', 'sarh', 'indexable'))->toBe(json_encode($on))
        ->and($read('RESPONSE_CACHE_ENABLED', 'responsecache', 'enabled'))->toBe(json_encode($on));
})->with([
    'unset in production' => [false, 'production', true],
    'unset in local' => [false, 'local', false],
    'empty in production' => ['', 'production', true],
    'false in production (staging)' => ['false', 'production', false],
    'empty in local' => ['', 'local', false],
    'true in local' => ['true', 'local', true],
]);
