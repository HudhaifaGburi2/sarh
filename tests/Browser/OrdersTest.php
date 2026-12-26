<?php

/*
 * An offer that becomes a contract and an order with its trucks, as our staff see it (ADR 0028). Screenshots for
 * docs/screenshots/step-33 land in tests/Browser/Screenshots. Every name and number here is invented.
 */

use App\Enums\OrderStatus;
use App\Enums\QuoteStatus;
use App\Filament\Resources\Loads\LoadResource;
use App\Filament\Resources\Orders\OrderResource;
use App\Filament\Resources\QuoteRequests\QuoteRequestResource;
use App\Loads\AcceptLoad;
use App\Models\Load;
use App\Models\Order;
use App\Models\Organization;
use App\Models\Product;
use App\Models\QuoteRequest;
use App\Models\Site;

it('shows the contract, the tons and the way to cancel an order', function (string $locale) {
    demoCatalogue();
    $admin = staff('admin');
    $admin->forceFill(['app_authentication_secret' => 'JBSWY3DPEHPK3PXP', 'name' => 'Sarh Admin'])->save();
    $isArabic = $locale === 'ar';
    $product = Product::query()->where('slug', '60-70')->firstOrFail();
    $client = ['company' => $isArabic ? 'شركة طرق تجريبية' : 'Example Roads Co.', 'customer_name' => $isArabic ? 'زبون تجريبي' : 'Example Client', 'phone_e164' => '+962790000001'];
    $quote = QuoteRequest::factory()->status(QuoteStatus::OfferSent)->create([
        ...$client, 'reference' => 'SO-20261219-JOR-000005-O', 'product_id' => $product->id, 'quantity_mt' => 170, 'country_iso3' => 'JOR', 'destination_port' => $isArabic ? 'العقبة' : 'Aqaba',
    ]);
    $merchant = Organization::factory()->create(['name' => $client['company']]);
    $site = Site::factory()->create(['name' => $isArabic ? 'مستودع تجريبي' : 'Example depot', 'city' => $isArabic ? 'العقبة' : 'Aqaba', 'country_iso3' => 'JOR', 'organization_id' => $merchant->id]);
    $order = Order::factory()->create([
        'merchant_id' => $merchant->id, 'product_id' => $product->id, 'destination_site_id' => $site->id, 'quantity_kg' => 100000, 'contract_reference' => 'SO-20261226-JOR-000004-C', 'incoterm' => 'DAP',
    ]);
    $load = Load::factory()->open(4)->create(['order_id' => $order->id, 'product_id' => $product->id, 'destination_site_id' => $site->id]);
    foreach (range(1, 2) as $i) {
        $driver = driverFor($load, ['full_name' => $isArabic ? "سائق تجريبي {$i}" : "Example Driver {$i}"]);
        $trip = app(AcceptLoad::class)($load->refresh(), $driver, asDriver($driver))->shipment;
    }
    giveCertificate($trip);

    $this->actingAs($admin);
    visit(route('filament.admin.language', $locale))->assertScript('document.documentElement.lang', $locale);
    $page = visit(OrderResource::getUrl('view', ['record' => $order]))->resize(1440, 900);
    foreach (['desktop' => [1440, 900], 'mobile' => [390, 844]] as $device => [$width, $height]) {
        $page->resize($width, $height)->navigate(QuoteRequestResource::getUrl('view', ['record' => $quote]))->wait(1);
        $page->script("[...document.querySelectorAll('button')].find((b) => b.getAttribute('wire:click')?.includes(\"mountAction('order'\")).click()");
        $page->wait(1.2)->assertScript("document.querySelector('.fi-modal-window input[id*=contract_reference]').value.endsWith('-JOR-000005-C')", true)
            ->assertNoJavaScriptErrors()->screenshot(false, "order-from-offer-{$locale}-{$device}");

        $page->navigate(OrderResource::getUrl('view', ['record' => $order]))->wait(1)->assertSee('SO-20261226-JOR-000004-C')->assertNoJavaScriptErrors()->screenshot(true, "order-{$locale}-{$device}");
        $page->script("[...document.querySelectorAll('button')].find((b) => b.getAttribute('wire:click')?.includes(\"mountAction('cancel'\")).click()");
        $page->wait(1.2)->assertSee(__('loads.order_actions.reason_hint', locale: $locale))->screenshot(false, "order-cancel-{$locale}-{$device}");
    }

    // More trucks than are left: said before it is announced, not forbidden.
    $page->resize(1440, 900)->navigate(LoadResource::getUrl('create', ['order' => $order->id]))->wait(1)
        ->fill('[id="form.trucks_needed"]', '3')->fill('[id="form.planned_kg_per_truck"]', '34')->click('[id="form.note"]')->wait(1.5)
        ->assertSee(trans_choice('loads.hints.too_many', 4, ['count' => 4, 'left' => __('loads.tons', ['tons' => '0'], $locale), 'total' => __('loads.tons', ['tons' => '100'], $locale)], $locale));
    $page->script('window.scrollTo(0, 0)');
    $page->wait(0.4)->screenshot(true, "load-too-many-{$locale}-desktop");
    $page->resize(390, 844)->wait(0.5)->screenshot(true, "load-too-many-{$locale}-mobile");
    expect($order->refresh()->status)->toBe(OrderStatus::InProgress);
})->with(['ar', 'en']);
