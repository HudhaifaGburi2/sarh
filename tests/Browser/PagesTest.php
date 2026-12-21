<?php

/*
 * Home and content pages (step 6), in both languages. Screenshots for
 * docs/screenshots/step-06 land in tests/Browser/Screenshots.
 */

use App\Filament\Pages\ManageSiteSettings;
use App\Filament\Resources\Pages\PageResource;
use App\Models\Market;
use App\Models\Page;
use Database\Seeders\ReferenceDataSeeder;

function pagesEditorAs(string $locale, string $role = 'editor'): void
{
    $user = staff($role);
    $user->forceFill(['app_authentication_secret' => 'JBSWY3DPEHPK3PXP'])->save();
    test()->actingAs($user);

    if ($locale === 'en') {
        // visit() is lazy: the assertion makes the browser actually open the page.
        visit(route('filament.admin.language', 'en'))->assertScript('document.documentElement.lang', 'en');
    }
}

/** Full-page screenshots show the stacked layout: a pinned section would leave blank screens. */
function stackForScreenshot(): string
{
    return 'document.documentElement.classList.remove("motion")';
}

it('shows the home page on desktop and mobile without sideways scrolling', function (string $locale) {
    $this->refreshApplicationWithLocale($locale);
    demoCatalogue(photos: true);

    foreach (['desktop' => [1440, 900], 'mobile' => [390, 844]] as $device => [$width, $height]) {
        $page = visit("/{$locale}")->resize($width, $height)
            ->assertNoJavaScriptErrors()
            ->assertVisible('[data-hero] h1')
            ->assertScript('document.documentElement.scrollWidth <= window.innerWidth', true);
        $page->wait(1.5)->screenshot(false, "home-hero-{$locale}-{$device}");
        $page->script(scrollThrough());
        $page->wait(2);
        $page->script(stackForScreenshot());
        $page->wait(0.5)->screenshot(true, "home-{$locale}-{$device}");
    }
})->with(['ar', 'en']);

it('scrolls natively and shows every block whole once it is on screen', function (string $locale) {
    $this->refreshApplicationWithLocale($locale);
    demoCatalogue(photos: true);

    // Blocks on screen (above the reveal line, 12% from the bottom) that are not fully shown.
    $faded = '[...document.querySelectorAll("[data-reveal]")].filter((e) => { const r = e.getBoundingClientRect(); '
        .'return r.top < innerHeight * .85 && r.bottom > 0 && getComputedStyle(e).opacity !== "1"; }).length';

    $page = visit("/{$locale}")->resize(1440, 900)->assertNoJavaScriptErrors();
    $page->wait(1)
        ->assertScript('document.documentElement.classList.contains("motion")', true)
        // The browser scrolls the page: no script takes over the wheel (ADR 0002).
        ->assertScript('document.documentElement.classList.contains("lenis")', false)
        // Text reveals as a whole block, never word by word or line by line.
        ->assertScript('document.querySelectorAll(".reveal-word").length', 0);

    foreach ([0.25, 0.5, 0.75] as $share) {
        $page->script("window.scrollTo(0, (document.documentElement.scrollHeight - innerHeight) * {$share})");
        // A reveal lasts 600ms after at most 180ms of delay.
        $page->wait(1)->assertScript($faded, 0);
    }
})->with(['ar', 'en']);

it('pins the product showcase and changes category as the page scrolls', function (string $locale) {
    $this->refreshApplicationWithLocale($locale);
    demoCatalogue(photos: true);

    $page = visit("/{$locale}")->resize(1440, 900)
        ->assertNoJavaScriptErrors()
        ->assertScript('getComputedStyle(document.querySelector(".showcase-stage")).position', 'sticky');

    foreach ([0, 1, 2] as $step) {
        $page->script("window.scrollTo(0, document.querySelector('[data-showcase-step=\"{$step}\"]').getBoundingClientRect().top + window.scrollY + 100)");
        $page->wait(1.4)
            ->assertAttribute("[data-showcase-panel=\"{$step}\"]", 'data-active', 'true')
            ->assertAttribute('.showcase-nav li:nth-child('.($step + 1).') a', 'aria-current', 'step')
            ->screenshot(false, "home-showcase-{$step}-{$locale}");
    }

    // With reduced motion (no html.motion) the panels stack and nothing is pinned.
    $page->script(stackForScreenshot());
    $page->assertScript('getComputedStyle(document.querySelector(".showcase-stage")).position', 'static')
        ->assertScript('getComputedStyle(document.querySelector("[data-showcase-panel=\"2\"]")).opacity', '1');
})->with(['ar', 'en']);

it('scrolls the featured grades in reading order', function (string $locale) {
    $this->refreshApplicationWithLocale($locale);
    demoCatalogue(photos: true);
    $position = 'Math.round(Math.abs(document.querySelector("[data-rail-track]").scrollLeft))';

    $page = visit("/{$locale}")->resize(390, 844)->assertNoJavaScriptErrors();
    $page->script('document.querySelector("[data-rail-track]").scrollIntoView({ block: "center" })');
    $page->wait(0.5)
        ->assertScript($position, 0)
        ->assertButtonDisabled('.rail-button:first-of-type')
        ->click('.rail-button:last-of-type')
        ->wait(1)
        ->assertScript("{$position} > 100", true)
        ->assertButtonEnabled('.rail-button:first-of-type')
        ->screenshot(false, "home-rail-{$locale}-mobile");
})->with(['ar', 'en']);

it('draws the routes on the markets map and names each market', function (string $locale) {
    $this->refreshApplicationWithLocale($locale);
    $this->seed(ReferenceDataSeeder::class);
    $jordan = Market::query()->where('country_iso3', 'JOR')->firstOrFail()->getTranslation('name', $locale);

    $page = visit("/{$locale}/markets")->resize(1440, 900)->assertNoJavaScriptErrors();
    $page->script('document.querySelector("[data-markets-map] svg").scrollIntoView({ block: "center" })');
    $page->wait(3)
        ->assertScript('document.querySelector(".map-routes").classList.contains("is-revealed")', true)
        // The last route has finished drawing.
        ->assertScript('getComputedStyle(document.querySelector(".map-routes path:last-child")).strokeDashoffset', '0px');

    // Each pin sits on its dot: its centre is within a pixel of the circle's.
    $page->assertScript('(() => { const pins = [...document.querySelectorAll(".map-pin")]; const dots = [...document.querySelectorAll("[data-markets-map] svg .fill-teal-300 circle")]; return pins.every((pin, i) => { const a = pin.getBoundingClientRect(), b = dots[i].getBoundingClientRect(); return Math.abs(a.x + a.width / 2 - (b.x + b.width / 2)) < 1.5 && Math.abs(a.y + a.height / 2 - (b.y + b.height / 2)) < 1.5; }); })()', true);

    // The pins are a mouse-over hint (the names are listed under the map).
    $page->hover(".map-pin[data-name=\"{$jordan}\"]");
    $page->wait(0.4)
        ->assertSeeIn('[data-map-pin] [role="tooltip"]:not([style*="display: none"])', $jordan)
        ->screenshot(false, "markets-map-{$locale}");
})->with(['ar', 'en']);

it('shows the content pages on desktop and mobile', function (string $locale) {
    $this->refreshApplicationWithLocale($locale);
    $this->seed(ReferenceDataSeeder::class);

    foreach (['about', 'quality', 'logistics', 'markets', 'contact', 'legal/privacy'] as $path) {
        $name = str_replace('/', '-', $path);
        $page = visit("/{$locale}/{$path}")->resize(1440, 900)
            ->assertNoJavaScriptErrors()
            ->assertScript('document.documentElement.scrollWidth <= window.innerWidth', true);
        $page->script(scrollThrough());
        $page->wait(1.5);
        $page->script(stackForScreenshot());
        $page->screenshot(true, "page-{$name}-{$locale}-desktop");
    }

    foreach (['about', 'contact'] as $path) {
        $page = visit("/{$locale}/{$path}")->resize(390, 844)
            ->assertNoJavaScriptErrors()
            ->assertScript('document.documentElement.scrollWidth <= window.innerWidth', true);
        $page->script(scrollThrough());
        $page->wait(1.5);
        $page->script(stackForScreenshot());
        $page->screenshot(true, "page-{$path}-{$locale}-mobile");
    }
})->with(['ar', 'en']);

it('lists the pages and edits one block by block in the admin', function (string $locale) {
    pagesEditorAs($locale);
    $home = Page::query()->where('slug', 'home')->firstOrFail();

    visit(PageResource::getUrl('index'))->resize(1440, 900)
        ->assertNoJavaScriptErrors()
        ->assertSee(__('pages.admin.many', locale: $locale), true)
        ->screenshot(false, "admin-pages-{$locale}");

    $page = visit(PageResource::getUrl('edit', ['record' => $home]))->resize(1440, 900)->assertNoJavaScriptErrors();
    $page->click('[x-on\\:click*="selectTab(\'content"]')
        ->wait(0.6)
        ->assertCount('.fi-fo-builder-item', $home->blocks()->count())
        ->screenshot(true, "admin-page-blocks-{$locale}");

    // Open the opening block: its fields come in Arabic and English pairs.
    $page->script('document.querySelector(".fi-fo-builder-item .fi-fo-builder-item-header-expand-action button")?.click()');
    $page->wait(0.6)->screenshot(false, "admin-page-hero-{$locale}");
})->with(['ar', 'en']);

it('edits the company settings', function (string $locale) {
    pagesEditorAs($locale, 'admin');

    visit(ManageSiteSettings::getUrl())->resize(1440, 900)
        ->assertNoJavaScriptErrors()
        ->assertSee(__('pages.settings.office', locale: $locale))
        ->screenshot(true, "admin-company-settings-{$locale}");
})->with(['ar', 'en']);
