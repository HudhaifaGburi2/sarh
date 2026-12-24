<?php

use App\Enums\BlockType;
use App\Models\Market;
use App\Models\Page;
use App\Pages\Showcase;
use App\Settings\SalesSettings;
use App\Settings\SiteSettings;
use App\Support\Countries;
use App\Support\MapProjection;
use Database\Seeders\ReferenceDataSeeder;

/** Replace a page's blocks with the given ones (type, data, and optionally is_visible). */
function pageWithBlocks(string $slug, array $blocks): Page
{
    $page = Page::query()->where('slug', $slug)->firstOrFail();
    $page->blocks()->delete();

    foreach ($blocks as $sort => $block) {
        $page->blocks()->create(['sort' => $sort, 'is_visible' => true, ...$block]);
    }

    return $page;
}

it('seeds every page of the site map, published and translated', function () {
    $pages = Page::query()->with('blocks')->orderBy('id')->get();

    expect($pages->pluck('slug')->sort()->values()->all())->toBe(collect(array_keys(Page::ROUTES))->sort()->values()->all())
        ->and($pages->every->is_published)->toBeTrue();

    foreach ($pages as $page) {
        expect($page->translationStatus())->toBe(['ar' => true, 'en' => true], $page->slug);
    }
});

it('builds the home page from its blocks, in order', function (string $locale) {
    $this->refreshApplicationWithLocale($locale);
    demoCatalogue();

    $this->get("/{$locale}")->assertOk()
        ->assertSeeInOrder(['data-hero', 'data-showcase', 'data-rail-track', 'data-markets-map'], false)
        ->assertSee(trans_choice('pages.showcase.grade_count', 7, ['count' => 7], $locale))
        // Figures and partners stay hidden until the company sets them.
        ->assertDontSee('data-count-to', false);
})->with(['ar', 'en']);

it('opens every content page in both languages', function (string $locale) {
    $this->refreshApplicationWithLocale($locale);
    $this->seed(ReferenceDataSeeder::class);

    foreach (['about', 'quality', 'logistics', 'markets', 'contact', 'legal/privacy', 'legal/terms'] as $path) {
        $this->get("/{$locale}/{$path}")->assertOk()->assertSee('<h1', false);
    }
})->with(['ar', 'en']);

it('shows a draft page to the staff who edit pages, with a banner, and to nobody else', function () {
    $this->refreshApplicationWithLocale('en');
    Page::query()->where('slug', 'about')->update(['is_published' => false]);

    $this->get('/en/about')->assertNotFound();

    $this->actingAs(staff('sales'));
    $this->get('/en/about')->assertNotFound();

    $this->actingAs(staff('editor'));
    $this->get('/en/about')->assertOk()
        ->assertSee(__('pages.draft'))
        ->assertSee('noindex, nofollow', false);
});

it('leaves out hidden blocks and keeps the order chosen in the admin', function () {
    $this->refreshApplicationWithLocale('en');
    pageWithBlocks('quality', [
        ['type' => BlockType::Statement, 'data' => ['text' => ['ar' => 'جملة أولى', 'en' => 'First statement']]],
        ['type' => BlockType::Statement, 'data' => ['text' => ['ar' => 'مخفية', 'en' => 'Hidden statement']], 'is_visible' => false],
        ['type' => BlockType::RichText, 'data' => ['body' => ['ar' => 'نص ثان', 'en' => 'Second text']]],
    ]);

    $this->get('/en/quality')->assertOk()
        ->assertSeeInOrder(['First statement', 'Second text'])
        ->assertDontSee('Hidden statement');
});

it('falls back to the Arabic, marked as Arabic, where the English is missing', function () {
    $this->refreshApplicationWithLocale('en');
    $page = pageWithBlocks('quality', [
        ['type' => BlockType::Statement, 'data' => ['text' => ['ar' => 'نبيع وفق المواصفة']]],
    ]);

    expect($this->get('/en/quality')->assertOk()->getContent())->toMatch('#<p[^>]*lang="ar"[^>]*>نبيع وفق المواصفة</p>#u')
        ->and($page->fresh()->translationStatus())->toBe(['ar' => true, 'en' => false]);
});

it('renders Markdown and drops raw HTML and unsafe links', function () {
    $this->refreshApplicationWithLocale('en');
    pageWithBlocks('terms', [
        ['type' => BlockType::RichText, 'data' => ['body' => [
            'ar' => "## العنوان\n\nنص",
            'en' => "## Delivery\n\n**Bold** <script>alert('x')</script> [a link](javascript:alert('x'))",
        ]]],
    ]);

    expect($this->get('/en/legal/terms')->assertOk()->getContent())
        ->toContain('<h2>Delivery</h2>')
        ->toContain('<strong>Bold</strong>')
        ->not->toContain("<script>alert('x')")
        ->not->toContain('javascript:alert');
});

it('shows the figures and the partners once they are set', function () {
    $this->refreshApplicationWithLocale('en');
    SiteSettings::fake([
        'stats' => [['value' => 12, 'suffix' => '+', 'label' => ['ar' => 'سوقًا نورّد إليها', 'en' => 'markets supplied']]],
        'partners' => [['name' => 'Example Inspection Co.', 'url' => 'https://inspection.example.test', 'logo' => null]],
    ]);

    $this->get('/en')->assertOk()
        // The figure is there from the first paint: it does not count up.
        ->assertSee('<span>12</span>', false)
        ->assertDontSee('data-count-to', false)
        ->assertSee('markets supplied')
        ->assertSee('Example Inspection Co.')
        ->assertSee('href="https://inspection.example.test"', false);
});

it('uses the hero photo chosen from the page photos, and shares it', function () {
    $this->refreshApplicationWithLocale('en');
    $page = Page::query()->where('slug', 'home')->firstOrFail();
    $photo = $page->addMedia(resource_path('images/source/placeholder-horizon.jpg'))->preservingOriginal()->toMediaCollection('gallery');
    $hero = $page->blocks()->where('type', BlockType::Hero->value)->firstOrFail();
    $hero->update(['data' => [...$hero->data, 'image' => $photo->id]]);

    expect($page->fresh()->shareImage()?->is($photo))->toBeTrue()
        ->and($this->get('/en')->assertOk()->getContent())->toContain('hero-media')->toContain("/{$photo->id}/");
});

it('reads the showcase facts from the published catalogue', function () {
    $this->refreshApplicationWithLocale('ar');
    demoCatalogue();

    $bitumen = collect(Showcase::panels())->firstWhere(fn (array $panel): bool => $panel['category']->slug === 'bitumen');

    expect(collect($bitumen['facts'])->pluck('label')->all())->toBe(['الدرجات', 'المواصفات', 'موانئ التحميل'])
        ->and($bitumen['facts'][0]['value'])->toBe('7 درجات')
        ->and(trans_choice('pages.showcase.grade_count', 2, ['count' => 2]))->toBe('درجتان')
        ->and(trans_choice('pages.showcase.grade_count', 11, ['count' => 11]))->toBe('11 درجة')
        ->and(Showcase::featuredGrades())->not->toBeEmpty();
});

it('projects places onto the region map and bows every route north', function () {
    $map = MapProjection::load('region');

    expect($map->project(30.03, 47.95))->toBe([266.2, 194.5])
        ->and($map->project(60.0, 10.0))->toBeNull()
        ->and(Countries::numeric('IRQ'))->toBe('368')
        ->and($map->path('IRQ'))->toStartWith('M')
        ->and(MapProjection::arc([0.0, 100.0], [100.0, 100.0]))->toBe('M0 100Q50 78 100 100')
        ->and(MapProjection::arc([100.0, 100.0], [0.0, 100.0]))->toBe('M100 100Q50 78 0 100');
});

it('maps and lists the active markets only', function () {
    $this->refreshApplicationWithLocale('en');
    $this->seed(ReferenceDataSeeder::class);
    Market::query()->where('country_iso3', 'IND')->update(['is_active' => false]);
    $active = Market::query()->active()->whereNot('country_iso3', 'IRQ')->whereNotNull('latitude')->count();

    $html = $this->get('/en/markets')->assertOk()->getContent();

    expect($html)->toContain('data-markets-map')->toContain('Jordan')->not->toContain('>India<')
        ->and(substr_count($html, 'class="map-pin'))->toBe($active)
        ->and(substr_count($html, 'pathLength="1"'))->toBe($active);
});

it('takes the office details from the company settings', function () {
    $this->refreshApplicationWithLocale('en');
    SiteSettings::fake([
        'phone_e164' => '+9647701234567',
        'office_address' => ['ar' => 'الكرادة، بغداد', 'en' => 'Karrada, Baghdad'],
        'map_url' => 'https://maps.example.test/office',
    ]);

    $this->get('/en/contact')->assertOk()
        ->assertSee('data-office-map', false)
        ->assertSee('Karrada, Baghdad')
        ->assertSee('+964 770 123 4567')
        ->assertSee('href="tel:+9647701234567"', false)
        ->assertSee('href="https://maps.example.test/office"', false);
});

// The owner sets the WhatsApp number in Settings › Sales; with no separate phone in
// Settings › Company, the footer and the contact page show that number, never a placeholder.
it('shows the WhatsApp number as the phone when no company phone is set', function (string $locale) {
    $this->refreshApplicationWithLocale($locale);
    SiteSettings::fake(['phone_e164' => '']);
    SalesSettings::fake(['whatsapp_number_e164' => '+9647701234567']);

    $this->get("/{$locale}/contact")->assertOk()
        ->assertDontSee('7XX')
        ->assertSee('href="tel:+9647701234567"', false)
        ->assertSee('+964 770 123 4567');

    expect(substr_count($this->get("/{$locale}")->getContent(), 'href="tel:+9647701234567"'))->toBe(1);
})->with(['ar', 'en']);

it('prefers the company phone, and shows no phone line when neither number is set', function () {
    $this->refreshApplicationWithLocale('en');
    SiteSettings::fake(['phone_e164' => '+9647801112222']);
    SalesSettings::fake(['whatsapp_number_e164' => '+9647701234567']);

    $this->get('/en')->assertOk()
        ->assertSee('href="tel:+9647801112222"', false)
        ->assertDontSee('href="tel:+9647701234567"', false);

    SiteSettings::fake(['phone_e164' => '']);
    SalesSettings::fake(['whatsapp_number_e164' => '']);

    $this->get('/en/contact')->assertOk()
        ->assertDontSee('7XX')
        ->assertDontSee('href="tel:', false);
});

it('leaves no dead WhatsApp button on the contact page while there is no number', function () {
    $this->refreshApplicationWithLocale('ar');
    $contact = 'href="'.url('/ar/contact').'"  data-track="whatsapp_open"';

    $this->get('/ar/about')->assertOk()->assertSee($contact, false);
    $this->get('/ar/contact')->assertOk()->assertDontSee($contact, false)
        ->assertSee('href="'.url('/ar/quote').'"  data-track="whatsapp_open"', false);
});
