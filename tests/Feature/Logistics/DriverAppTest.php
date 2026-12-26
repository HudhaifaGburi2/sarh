<?php

use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;

it('is off until its switch is on', function () {
    $this->get('/driver')->assertNotFound();
    $this->get('/driver/sw.js')->assertNotFound();
    $this->postJson('/api/v1/auth/otp', ['phone' => '07700000001'])->assertNotFound();
    $this->get('/ar/account')->assertNotFound();
});

it('serves the app in both languages without personal data or indexing', function () {
    openPhoneLogin();
    $this->get('/driver')->assertOk()->assertSee('lang="ar" dir="rtl"', false)->assertSee('data-send', false)->assertHeader('X-Robots-Tag', 'noindex');
    $this->get('/driver/en')->assertOk()->assertSee('lang="en" dir="ltr"', false)->assertSee(__('driver.welcome.title', [], 'en'));

    config(['sarh.whatsapp.token' => null]);
    $this->get('/driver')->assertOk()->assertSee('data-closed', false)->assertDontSee('data-send', false);
});

it('is installable and keeps only its own files on the phone', function () {
    openPhoneLogin();
    $this->get('/driver/manifest-en.webmanifest')->assertOk()->assertHeader('Content-Type', 'application/manifest+json')
        ->assertJson(['start_url' => '/driver/en', 'scope' => '/driver', 'display' => 'standalone', 'lang' => 'en']);

    $worker = $this->get('/driver/sw.js')->assertOk()->assertHeader('Service-Worker-Allowed', '/driver')->getContent();
    preg_match('/const FILES = (\[.*\]);/', $worker, $files);
    $files = json_decode($files[1], true);
    expect($files)->toContain('/driver', '/driver/en');
    foreach (array_diff($files, ['/driver', '/driver/en']) as $file) {
        expect($file)->toStartWith('/build/')->and(is_file(public_path($file)))->toBeTrue();
    }
});

it('finds the app and the API when routes are cached', function () {
    Artisan::call('route:trans:cache');

    try {
        $this->tearDown();
        $this->setUp();
        $routes = app('router')->getRoutes();
        expect(app()->routesAreCached())->toBeTrue()
            ->and($routes->match(Request::create('/driver/en', 'GET'))->getName())->toBe('driver.app')
            ->and($routes->match(Request::create('/api/v1/me', 'GET'))->getName())->toBe('api.v1.me');
    } finally {
        Artisan::call('route:trans:clear');
    }
});

it('describes every API route in docs/api/openapi.json', function () {
    $described = json_decode((string) file_get_contents(base_path('docs/api/openapi.json')), true)['paths'];
    $documented = collect($described)->flatMap(fn (array $methods, string $path) => array_map(fn (string $method) => strtoupper($method)." /api/v1{$path}", array_values(array_intersect(array_keys($methods), ['get', 'put', 'post', 'delete']))));
    $routes = collect(Route::getRoutes()->getRoutes())->filter(fn ($route) => str_starts_with((string) $route->getName(), 'api.v1.'))
        ->map(fn ($route) => $route->methods()[0].' /'.$route->uri());

    expect($documented->sort()->values()->all())->toBe($routes->sort()->values()->all());
});

it('has the same texts in Arabic and English', function (string $file) {
    $keys = fn (string $locale) => array_keys(Arr::dot(require lang_path("{$locale}/{$file}.php")));
    expect($keys('ar'))->toEqualCanonicalizing($keys('en'));
})->with(['account', 'certificates', 'customs', 'driver', 'driver_sheet', 'loads', 'logistics', 'loyalty', 'news', 'partners', 'pay', 'permits', 'refusals', 'shipments']);

it('rolls the tables back', function () {
    $migration = require database_path('migrations/2026_12_23_100100_create_logistics_tables.php');
    $readings = require database_path('migrations/2026_12_23_100300_create_driver_readings_table.php');
    $loads = require database_path('migrations/2026_12_23_200000_create_loads_and_shipments_tables.php');
    $certificates = require database_path('migrations/2026_12_24_100000_create_loading_certificates_tables.php');
    $delivery = require database_path('migrations/2026_12_25_100000_add_delivery_and_driver_pay.php');
    $push = require database_path('migrations/2026_12_26_100000_add_push_and_late_trips.php');
    $expected = require database_path('migrations/2026_12_27_100000_add_expected_arrival.php');
    $loyalty = require database_path('migrations/2026_12_28_100000_create_loyalty_tables.php');
    $customs = require database_path('migrations/2026_12_29_100000_create_customs_tables.php');
    $ton = require database_path('migrations/2027_01_01_100000_pay_by_the_ton.php');
    $factory = require database_path('migrations/2027_01_01_100100_pay_the_factory.php');
    $slips = require database_path('migrations/2026_12_31_100000_create_weigh_slips_table.php');
    $factories = require database_path('migrations/2027_01_09_100100_link_each_contract_to_one_factory.php');
    $permits = require database_path('migrations/2027_01_10_100000_create_permit_lists_tables.php');
    $permits->down();
    expect(Schema::hasTable('permit_lists'))->toBeFalse()->and(Schema::hasColumn('sites', 'needs_permit'))->toBeFalse();
    $factories->down();
    $factory->down();
    $ton->down();
    expect(Schema::hasTable('factory_payments'))->toBeFalse()->and(Schema::hasColumn('shipments', 'driver_rate'))->toBeFalse();
    $slips->down();
    expect(Schema::hasTable('weigh_slips'))->toBeFalse();
    $customs->down();
    expect(Schema::hasTable('customs_papers'))->toBeFalse()->and(Schema::hasColumn('shipments', 'border_site_id'))->toBeFalse()->and(Schema::hasColumn('products', 'hs_code'))->toBeFalse();
    $loyalty->down();
    expect(Schema::hasTable('loyalty_rewards'))->toBeFalse()->and(Schema::hasColumn('loads', 'public_at'))->toBeFalse();
    $expected->down();
    expect(Schema::hasColumn('shipments', 'expected_on'))->toBeFalse();
    $push->down();
    expect(Schema::hasTable('push_subscriptions'))->toBeFalse()->and(Schema::hasColumn('shipments', 'late_told_at'))->toBeFalse();
    $delivery->down();
    expect(Schema::hasColumn('shipments', 'driver_paid'))->toBeFalse();
    $certificates->down();
    expect(Schema::hasColumn('products', 'density_min'))->toBeFalse();
    $loads->down();
    $readings->down();
    $migration->down();
    expect(Schema::hasTable('drivers'))->toBeFalse()->and(Schema::hasColumn('quote_requests', 'client_id'))->toBeTrue();
    $migration->up();
    $readings->up();
    $loads->up();
    $certificates->up();
    $delivery->up();
    $push->up();
    $expected->up();
    $loyalty->up();
    $customs->up();
    $slips->up();
    $ton->up();
    $factory->up();
    $factories->up();
    $permits->up();
    expect(Schema::hasTable('driver_payments'))->toBeTrue()->and(Schema::hasTable('driver_readings'))->toBeTrue()->and(Schema::hasTable('load_places'))->toBeTrue()->and(Schema::hasTable('certificate_seals'))->toBeTrue();
});

it('lets only the driver app ask where the phone is', function () {
    config(['sarh.features.driver_app' => true]);
    foreach (['/driver', '/driver/en'] as $app) {
        expect($this->get($app)->assertOk()->headers->get('Permissions-Policy'))->toContain('geolocation=(self)');
    }
    expect($this->get('/admin/login')->headers->get('Permissions-Policy'))->toContain('geolocation=()');
});
