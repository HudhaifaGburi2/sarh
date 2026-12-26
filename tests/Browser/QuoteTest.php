<?php

/*
 * The quote sheet, the /quote page and the quote pipeline in the admin, in both languages.
 * Screenshots for docs/screenshots/step-05 land in tests/Browser/Screenshots.
 */

use App\Enums\QuoteStatus;
use App\Filament\Pages\ManageSalesSettings;
use App\Filament\Resources\QuoteRequests\QuoteRequestResource;
use App\Models\Product;
use App\Models\QuoteRequest;
use App\Quotes\SubmitQuote;
use App\Settings\SalesSettings;

const SHEET_READY = '#quote-sheet[open] [data-quote-form] form';

/** Fill every required field of the open sheet (or the /quote page). */
function fillQuote(mixed $page, string $name = 'Ahmad Khalid'): mixed
{
    return $page->fill('#f-name', $name)
        ->fill('#f-company', 'Modern Roads Co.')
        ->select('#f-country', 'JOR')
        ->fill('#f-destination', 'Aqaba')
        ->fill('#f-phone', '0791234567')
        ->fill('#f-quantity', '5000')
        ->click('[data-quote-form] label:has(input[name="packing"][value="drums_180kg"])')
        ->check('#f-consent');
}

/** The browser stands in for window.open: no real WhatsApp window in tests. */
function stubPopup(): string
{
    return 'window.__popup = { document: { title: "", body: {} }, location: { href: "" }, opener: 1, closed: false, close() { this.closed = true; } }; window.open = () => window.__popup;';
}

it('sends a request from a grade card, opens WhatsApp and shows its number', function (string $locale) {
    $this->refreshApplicationWithLocale($locale);
    $grade = demoCatalogue(photos: true);
    SalesSettings::fake(['whatsapp_number_e164' => '+9647701234567']);

    $page = visit("/{$locale}/products/bitumen")->resize(1440, 900);
    $page->script(stubPopup());
    $page->click("[data-grade-card] a[href*=\"/quote?product={$grade->id}\"]")
        ->wait(1.5)
        ->assertPresent(SHEET_READY)
        ->assertPresent("[data-quote-product=\"{$grade->id}\"]")
        ->assertSeeIn('#quote-sheet', $grade->getTranslation('name', $locale))
        ->assertScript('location.pathname', "/{$locale}/products/bitumen")
        ->screenshot(false, "quote-sheet-{$locale}-desktop");

    fillQuote($page)->click('[data-quote-submit]')
        ->wait(1.5)
        ->assertPresent('[data-quote-success]')
        ->assertScript('window.__popup.location.href.startsWith("https://wa.me/9647701234567?text=")', true)
        ->assertAttributeContains('[data-quote-whatsapp]', 'href', 'https://wa.me/9647701234567')
        ->assertNoJavaScriptErrors()
        ->screenshot(false, "quote-success-{$locale}-desktop");

    $quote = QuoteRequest::sole();
    expect($quote->locale)->toBe($locale)
        ->and($quote->product_id)->toBe($grade->id)
        ->and($quote->media_id)->toBe($grade->photos()->first()->id)
        ->and($quote->whatsapp_opened_at)->not->toBeNull();
    $page->assertSeeIn('[data-quote-reference]', $quote->reference);
})->with(['ar', 'en']);

it('opens as a bottom sheet on phones at 60% and grows to 95% when typing', function (string $locale) {
    $this->refreshApplicationWithLocale($locale);
    demoCatalogue(photos: true);
    $height = 'Math.round(document.getElementById("quote-sheet").getBoundingClientRect().height / innerHeight * 100)';

    $page = visit("/{$locale}/products/bitumen/60-70")->resize(390, 844)
        ->click('[data-sticky-quote] a')
        ->wait(1.5)
        ->assertPresent(SHEET_READY)
        ->assertScript($height, 60)
        // The sticky bar and the WhatsApp button step aside while the sheet is open.
        ->assertScript('document.querySelector("[data-sticky-quote]").getBoundingClientRect().top >= innerHeight', true)
        ->screenshot(false, "quote-sheet-{$locale}-mobile");

    $page->click('#f-phone')->wait(0.6)->assertScript($height, 95)
        ->screenshot(false, "quote-sheet-{$locale}-mobile-full")
        ->assertNoJavaScriptErrors();
})->with(['ar', 'en']);

it('explains what is missing and focuses the first field to fix', function () {
    $this->refreshApplicationWithLocale('ar');
    demoCatalogue();

    visit('/ar/products/bitumen/60-70')->resize(1440, 900)
        ->click('[data-primary-quote]')
        ->wait(1.5)
        ->assertPresent(SHEET_READY)
        ->click('[data-quote-submit]')
        ->wait(1.2)
        ->assertAttribute('#f-name', 'aria-invalid', 'true')
        ->assertFocused('#f-quantity')
        ->assertSeeIn('#quote-sheet', 'هذا الحقل مطلوب.')
        ->assertSeeIn('#quote-sheet', 'نحتاج موافقتك لنتواصل معك بخصوص الطلب.')
        ->screenshot(false, 'quote-errors-ar');

    expect(QuoteRequest::count())->toBe(0);
});

it('remembers the contact details for the next request, with a way to clear them', function () {
    $this->refreshApplicationWithLocale('en');
    demoCatalogue();

    $page = visit('/en/products/bitumen/60-70')->resize(1440, 900)
        ->click('[data-primary-quote]')
        ->wait(1.5);
    fillQuote($page, 'Sam Lee')->click('[data-quote-submit]')->wait(1.5)->assertPresent('[data-quote-success]');

    // A general request from the header, on another page: the details come back.
    $page->navigate('/en/products')
        ->click('#site-header [data-track="quote_open"]:visible')
        ->wait(1.5)
        ->assertPresent(SHEET_READY)
        ->assertValue('#f-name', 'Sam Lee')
        ->assertValue('#f-phone', '0791234567')
        ->assertVisible('[data-quote-remembered]')
        ->screenshot(false, 'quote-remembered-en');

    $page->click('[data-quote-remembered] button')->wait(0.4)
        ->assertValue('#f-name', '')
        ->assertValue('#f-company', '')
        ->assertScript('localStorage.getItem("sarh.quote.contact")', null)
        ->assertNoJavaScriptErrors();
});

it('shows the request form on /quote on desktop and mobile', function (string $locale) {
    $this->refreshApplicationWithLocale($locale);
    $grade = demoCatalogue(photos: true);

    foreach (['desktop' => [1440, 900], 'mobile' => [390, 844]] as $device => [$width, $height]) {
        visit("/{$locale}/quote?product={$grade->id}")->resize($width, $height)
            ->assertNoJavaScriptErrors()
            ->assertPresent("[data-quote-product=\"{$grade->id}\"]")
            ->assertNotPresent('#quote-sheet')
            ->assertScript('document.documentElement.scrollWidth <= window.innerWidth', true)
            ->wait(1)
            ->screenshot(true, "quote-page-{$locale}-{$device}");
    }
})->with(['ar', 'en']);

it('shows the pipeline to sales in the admin', function (string $locale) {
    $grade = demoCatalogue(photos: true);
    $other = Product::query()->where('slug', 'granular')->first() ?? $grade;
    $photo = $grade->photos()->first();
    $statuses = [QuoteStatus::New, QuoteStatus::New, QuoteStatus::Contacted, QuoteStatus::OfferSent, QuoteStatus::Won, QuoteStatus::Lost];

    foreach ($statuses as $i => $status) {
        $product = $i % 2 ? $other : $grade;
        QuoteRequest::factory()->status($status)->create([
            'product_id' => $product->id,
            'media_id' => $product->is($grade) ? $photo->id : null,
            'product_snapshot' => SubmitQuote::snapshot($product, $product->is($grade) ? $photo : null, 'ar'),
            'created_at' => now()->subDays($i),
        ]);
    }
    $quote = QuoteRequest::query()->oldest('id')->first();
    $quote->notes()->create(['body' => 'اتصلنا بالعميل، ينتظر العرض.']);

    test()->actingAs(staff('sales'));
    if ($locale === 'en') {
        visit(route('filament.admin.language', 'en'))->assertScript('document.documentElement.lang', 'en');
    }

    visit('/admin')->resize(1440, 900)->wait(1.5)
        ->assertNoJavaScriptErrors()
        ->assertSee($quote->reference)
        ->screenshot(true, "admin-dashboard-{$locale}");

    visit(QuoteRequestResource::getUrl('index'))->resize(1440, 900)
        ->assertNoJavaScriptErrors()
        ->assertSee($quote->reference)
        ->screenshot(false, "admin-quotes-{$locale}");

    visit(QuoteRequestResource::getUrl('view', ['record' => $quote]))->resize(1440, 900)
        ->assertNoJavaScriptErrors()
        ->assertSee('اتصلنا بالعميل')
        ->assertPresent('[data-quote-timeline]')
        ->screenshot(true, "admin-quote-{$locale}");

    visit(QuoteRequestResource::getUrl('board'))->resize(1440, 900)
        ->assertNoJavaScriptErrors()
        ->assertScript('document.querySelectorAll("[data-quote-card]").length', 6)
        ->screenshot(false, "admin-board-{$locale}");
})->with(['ar', 'en']);

it('moves a card across the board by dragging it', function () {
    QuoteRequest::factory()->create();
    $quote = QuoteRequest::sole();
    test()->actingAs(staff('sales'));

    visit(QuoteRequestResource::getUrl('board'))->resize(1440, 900)
        ->drag("[data-quote-card=\"{$quote->id}\"]", '[data-status="contacted"]')
        ->wait(1.2)
        ->assertPresent("[data-status=\"contacted\"] [data-quote-card=\"{$quote->id}\"]")
        ->assertNoJavaScriptErrors();

    expect($quote->refresh()->status)->toBe(QuoteStatus::Contacted);
});

it('previews the WhatsApp message while the template is edited', function (string $locale) {
    demoCatalogue();
    $admin = staff('admin');
    $admin->forceFill(['app_authentication_secret' => 'JBSWY3DPEHPK3PXP'])->save();
    test()->actingAs($admin);
    if ($locale === 'en') {
        visit(route('filament.admin.language', 'en'))->assertScript('document.documentElement.lang', 'en');
    }

    $page = visit(ManageSalesSettings::getUrl())->resize(1440, 900)
        ->assertNoJavaScriptErrors()
        ->assertSeeIn('[data-message-preview="ar"]', 'بيتومين')
        ->screenshot(true, "admin-sales-settings-{$locale}");

    $page->fill('[lang="en"][id$="whatsapp_template_en"]', 'Quote {reference} for {company}')
        ->wait(1.5)
        ->assertSeeIn('[data-message-preview="en"]', 'for Modern Roads Co.');
})->with(['ar', 'en']);
