<?php

/* A report is issued for every new contract, or every two months with the same client, and less often for sulfur: no text promises one for every shipment (ADR 0025). */

use App\Models\Page;
use App\Models\ProductCategory;

const REWORDING = 'migrations/2027_01_14_100000_say_when_inspection_reports_are_issued.php';
const FIRST_TEXTS = ['ar' => 'فحص مستقل عند التحميل، وشهادة تحليل لكل شحنة وفق طرق ASTM وEN.', 'en' => 'Independent inspection at loading, and a certificate of analysis for every shipment to ASTM and EN methods.'];

it('promises no inspection or certificate of every shipment on any page', function (string $locale) {
    $this->refreshApplicationWithLocale($locale);
    demoCatalogue();
    $this->artisan('sarh:products --replace')->assertSuccessful();

    foreach (['', '/products', '/products/bitumen', '/products/sulfur', '/products/bitumen/60-70', '/quality', '/about', '/logistics', '/markets', '/quote', '/legal/terms'] as $path) {
        $html = $this->get("/{$locale}{$path}")->assertOk()->getContent();

        expect($html)->not->toMatch('/(inspect|certificat|test)[^.<]{0,60}(every|each) (shipment|cargo|batch)/i')
            ->not->toMatch('/(every|each) (shipment|cargo|batch)[^.<]{0,60}(inspected|certificate)/i')
            ->not->toMatch('/Samples from every batch|Certified specifications|certified specifications/')
            ->not->toMatch('/(فحص|شهادة|تُفحص)[^.<]{0,60}كل (شحنة|دفعة)/u')->not->toMatch('/لكل شحنة|من كل دفعة/u');
    }

    $this->get("/{$locale}/products/bitumen")->assertSee(__('catalogue.faq.1.a'));
})->with(['ar', 'en']);

it('corrects the first texts of the live site and leaves what staff wrote', function () {
    $home = Page::query()->where('slug', 'home')->sole();
    $block = $home->blocks()->create(['type' => 'feature_list', 'sort' => 90, 'data' => ['title' => ['ar' => 'عنوان', 'en' => null], 'show' => true, 'items' => [
        ['title' => ['ar' => 'الجودة والفحص', 'en' => 'Quality and inspection'], 'text' => FIRST_TEXTS],
        ['title' => ['ar' => 'نصنا', 'en' => 'Ours'], 'text' => ['ar' => 'نص كتبه الفريق لكل شحنة.', 'en' => FIRST_TEXTS['en'].' And more.']],
    ]]]);
    $quality = Page::query()->where('slug', 'quality')->sole();
    $quality->update(['summary' => ['ar' => 'مواصفات معتمدة وفحص مستقل لكل شحنة.', 'en' => 'Certified specifications and independent inspection of every shipment.']]);
    $card = ProductCategory::factory()->create(['description' => ['ar' => 'القيم نموذجية. شهادة الفحص تبيّن قيم كل شحنة.', 'en' => 'Written by staff.']]);

    $migration = require database_path(REWORDING);
    $migration->up();
    $migration->up();

    $data = $block->refresh()->data;
    expect($data['items'][0]['text'])->toBe(['ar' => 'يصدر تقرير فحص مستقل مع كل عقد بيتومين جديد، وتصدر تقارير فحص للكبريت أيضاً.', 'en' => 'An independent inspection report is issued for every new bitumen contract, and reports are issued for sulfur too.'])
        ->and($data['items'][0]['title']['en'])->toBe('Quality and inspection')
        ->and($data['items'][1]['text'])->toBe(['ar' => 'نص كتبه الفريق لكل شحنة.', 'en' => FIRST_TEXTS['en'].' And more.'])
        ->and($data['show'])->toBeTrue()->and($data['title']['en'])->toBeNull()
        ->and($quality->refresh()->getTranslations('summary'))->toBe(['ar' => 'مواصفات معتمدة وتقارير فحص مستقلة.', 'en' => 'Recognised specifications and independent inspection reports.'])
        ->and($card->refresh()->getTranslations('description'))->toBe(['ar' => 'القيم نموذجية. القيم الملزمة هي ما يُثبت في العقد.', 'en' => 'Written by staff.']);
});
