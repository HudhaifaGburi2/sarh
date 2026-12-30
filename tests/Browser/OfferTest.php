<?php

/*
 * A price for a quotation request (ADR 0035): staff send it from the admin, the client reads it in the bot and in their account.
 * Screenshots for docs/screenshots/step-45 land in tests/Browser/Screenshots. Names, numbers and prices here are invented.
 */

use App\Filament\Pages\ManageSalesSettings;
use App\Filament\Pages\WhatsAppSimulator;
use App\Filament\Resources\QuoteRequests\QuoteRequestResource;
use App\Models\QuoteOffer;
use App\Models\QuoteRequest;
use App\Models\WhatsAppConversation;

it('sends a price from the admin to the client in the bot', function (string $locale) {
    config(['sarh.features.whatsapp_bot' => true, 'sarh.whatsapp.gateway' => 'simulator']);
    $grade = demoCatalogue();
    $this->actingAs(operator('admin'));
    visit(route('filament.admin.language', $locale))->assertScript('document.documentElement.lang', $locale);
    $phone = '+962790000001';
    $quote = QuoteRequest::factory()->create([
        'reference' => 'SO-20261230-JOR-000005-O', 'locale' => $locale, 'phone_e164' => $phone, 'source_url' => null, 'product_id' => $grade->id, 'product_snapshot' => ['name' => $grade->localized('name', $locale)->text, 'standard' => 'ASTM D946'],
        'customer_name' => $locale === 'ar' ? 'أحمد خالد' : 'Test Buyer', 'company' => $locale === 'ar' ? 'شركة تجريبية' : 'Test Trading', 'country_iso3' => 'JOR', 'destination_port' => $locale === 'ar' ? 'العقبة' : 'Aqaba',
        'quantity_mt' => 500, 'incoterm' => null, 'payment_terms' => null,
    ]);
    $last = '#sim-chat [data-from="bot"]:last-of-type';

    // The client asks by the number of the request.
    $chat = visit(WhatsAppSimulator::getUrl())->resize(390, 844)->wait(1)->fill('#sim-phone', $phone)->wait(0.5)->fill('#sim-text', $quote->reference)->click('#sim-send')->wait(1)
        ->assertSeeIn('#sim-chat', $quote->reference)->assertPresent("{$last} [data-button=\"buy.requests\"]");
    $chat->screenshot(true, "offer-status-{$locale}-mobile");
    $chat->click("{$last} [data-button=\"buy.requests\"]")->wait(1)->click("{$last} summary")->assertPresent("{$last} [data-button=\"buy.request:{$quote->reference}\"]")->screenshot(true, "offer-list-{$locale}-mobile");
    WhatsAppConversation::query()->where('phone_e164', $phone)->sole()->update(['locale' => $locale]);

    $page = visit(QuoteRequestResource::getUrl('view', ['record' => $quote]))->resize(1440, 1000)->wait(1)
        ->click(__('quote.admin.offer.send', [], $locale))->wait(1)
        ->fill('input[id$="price_per_ton"]', '100')->wait(0.3)->fill('textarea[id$="note"]', $locale === 'ar' ? 'السعر يشمل النقل حتى المخزن.' : 'The price includes transport to your store.')->wait(2)
        ->assertSeeIn('[data-message-preview]', '50,000 USD')->assertNoJavaScriptErrors();
    $page->screenshot(false, "offer-form-{$locale}-desktop");
    $page->resize(390, 844)->wait(0.5)->assertScript('document.documentElement.scrollWidth <= innerWidth', true)->screenshot(false, "offer-form-{$locale}-mobile");
    $page->resize(1440, 1000)->wait(0.5)->click(__('quote.admin.offer.submit', [], $locale))->wait(2)->assertSee('100 USD');
    expect(QuoteOffer::query()->sole()->message())->not->toBeNull();
    $page->screenshot(true, "offer-sent-{$locale}-desktop");

    $chat = visit(WhatsAppSimulator::getUrl())->resize(390, 844)->wait(1)->fill('#sim-phone', $phone)->wait(1)->assertSeeIn('#sim-chat', '50,000 USD')->assertNoJavaScriptErrors();
    $chat->screenshot(true, "offer-received-{$locale}-mobile");
    $chat->resize(1440, 900)->wait(0.5)->screenshot(true, "offer-received-{$locale}-desktop");

    $page = visit(ManageSalesSettings::getUrl())->resize(1440, 900)->wait(1)->assertSee(__('quote.settings.offers', [], $locale))->assertNoJavaScriptErrors();
    $page->screenshot(true, "offer-template-{$locale}-desktop");
})->with(['ar', 'en']);
