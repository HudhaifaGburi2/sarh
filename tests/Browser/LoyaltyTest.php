<?php

/*
 * The drivers' loyalty program: points and rewards in the driver app, a load that opens to the
 * higher levels first, an invitation, and the office's side. Screenshots for
 * docs/screenshots/step-18 land in tests/Browser/Screenshots. Every name and number is invented.
 */

use App\Enums\DriverStatus;
use App\Enums\PlaceStatus;
use App\Enums\RewardKind;
use App\Enums\RewardStatus;
use App\Enums\ShipmentStatus;
use App\Enums\Source;
use App\Filament\Pages\ManageLoyaltySettings;
use App\Filament\Resources\Drivers\DriverResource;
use App\Filament\Resources\LoyaltyRequests\LoyaltyRequestResource;
use App\Filament\Resources\LoyaltyRewards\LoyaltyRewardResource;
use App\Loads\RunLoad;
use App\Loyalty\AwardTrip;
use App\Loyalty\ChooseReward;
use App\Loyalty\CorrectPoints;
use App\Loyalty\Invitations;
use App\Loyalty\Points;
use App\Loyalty\SettleReward;
use App\Models\Driver;
use App\Models\Load;
use App\Models\LoyaltyRequest;
use App\Models\LoyaltyReward;
use App\Models\Product;
use App\Models\Shipment;
use App\Support\Origin;

beforeEach(function (): void {
    openPhoneLogin();
    demoCatalogue();
    loyaltyProgram();
    $this->office = staff('admin');
    $this->office->forceFill(['app_authentication_secret' => 'JBSWY3DPEHPK3PXP', 'name' => 'Sarh Admin'])->save();
    $this->fuel = LoyaltyReward::factory()->create(['stock' => 12]);
    LoyaltyReward::factory()->create(['name_ar' => 'تبديل زيت وفلاتر', 'name_en' => 'Oil and filters', 'kind' => RewardKind::Truck, 'points' => 180, 'cost_usd' => '40']);
    LoyaltyReward::factory()->create(['name_ar' => 'سلة رمضان للعائلة', 'name_en' => 'Ramadan basket', 'kind' => RewardKind::Family, 'points' => 400, 'cost_usd' => '90']);
});

/** Seven trips behind them this year: silver, with the points of the last three. */
function loyalDriver(string $name = 'سائق تجريبي أول المثال'): Driver
{
    $driver = Driver::factory()->complete(DriverStatus::Approved)->create(['full_name' => $name, 'is_available' => true])->load('user');
    pastTrips($driver, 4);
    Shipment::factory()->count(3)->driven(ShipmentStatus::Closed, $driver)->create(['closed_at' => now()->subDays(5)])->each(fn (Shipment $trip) => app(AwardTrip::class)($trip));
    app(CorrectPoints::class)($driver, 100, 'نقلات قبل بدء البرنامج', test()->office);

    return $driver;
}

it('shows points, level and rewards, and lets the driver choose one and call it off', function (string $locale) {
    $driver = loyalDriver();
    $this->actingAs($driver->user);
    $page = driverAt('', $locale)->assertVisible('[data-open-points]');
    driverScreen($page, "driver-points-home-{$locale}-mobile");

    $page->click('[data-open-points]')->wait(1)->assertPresent('[data-standing][data-level="2"]')->assertSeeIn('[data-points]', '160');
    driverScreen($page, "driver-points-{$locale}-mobile");
    $page->click("[data-reward='{$this->fuel->id}'] [data-choose]")->wait(0.3)->assertVisible("[data-reward='{$this->fuel->id}'] [data-sure]");
    driverScreen($page, "driver-reward-sure-{$locale}-mobile");
    $page->click("[data-reward='{$this->fuel->id}'] [data-yes]")->wait(1.2)->assertVisible('[data-chosen]')->assertSeeIn('[data-points]', '60')->assertPresent('[data-request="requested"]')
        ->assertMissing('[data-choose]:not([style*="none"])');
    driverScreen($page, "driver-reward-chosen-{$locale}-mobile");
    expect(LoyaltyRequest::sole()->status)->toBe(RewardStatus::Requested)->and($this->fuel->refresh()->stock)->toBe(11);

    $page->click('[data-call-off]')->wait(1.2)->assertPresent('[data-request="cancelled"]')->assertSeeIn('[data-points]', '160');
    expect(Points::of($driver))->toBe(160)->and($this->fuel->refresh()->stock)->toBe(12);
    $page->resize(1440, 900)->wait(0.4);
    driverScreen($page, "driver-points-{$locale}-desktop");
    $page->assertScript('decodeURIComponent(document.querySelector("[data-invite] a").href).endsWith("/driver?from='.$driver->refresh()->invite_code.'")', true);
})->with(['ar', 'en']);

it('tells a driver why they do not go ahead of others, and until when', function (string $locale) {
    $driver = loyalDriver();
    $this->actingAs($driver->user);
    driverAt('points', $locale)->wait(1)->assertPresent('[data-standing]')->assertMissing('[data-held]');

    foreach ([30, 12, 3] as $daysAgo) {
        Load::factory()->create()->places()->create(['driver_id' => $driver->id, 'vehicle_id' => $driver->vehicle_id, 'status' => PlaceStatus::Left, 'source' => Source::App, 'is_late' => true, 'ended_at' => now()->subDays($daysAgo)]);
    }
    $page = driverAt('points', $locale)->wait(1)->assertVisible('[data-held]');
    driverScreen($page, "driver-points-held-{$locale}-mobile");
})->with(['ar', 'en']);

it('tells a driver when a new load opens for them, and opens it by itself', function (string $locale) {
    $load = Load::factory()->create(['product_id' => Product::query()->where('slug', '60-70')->value('id'), 'early_access' => true]);
    $driver = driverFor($load);
    app(RunLoad::class)->publish($load);
    $this->actingAs($driver->user);
    $page = driverAt("load-{$load->id}", $locale)->assertVisible('[data-refusal="not_yet"]')->assertMissing('[data-take]');
    driverScreen($page, "driver-load-not-yet-{$locale}-mobile");

    $load->refresh()->forceFill(['public_at' => now()])->save();
    $page->wait(16.5)->assertMissing('[data-refusal]')->assertVisible('[data-take]')->assertNoJavaScriptErrors();
})->with(['ar', 'en']);

it('remembers who invited a new driver until they sign in', function () {
    $inviter = loyalDriver();
    $code = Invitations::code($inviter);
    $page = visit("/driver?from={$code}")->resize(390, 844)->wait(1)->assertScript('location.search', '')->assertScript('localStorage.getItem("sarh.driver.from")', $code);

    // Another day, from the home screen.
    $page->navigate('/driver')->wait(1)->fill('#d-phone', '07700000077')->click('[data-send]')->wait(1);
    $page->fill('#d-code', sentCode())->click('[data-verify]')->wait(1.5)->assertPresent('[data-view="paper"]')->assertScript('localStorage.getItem("sarh.driver.from")', null)->assertNoJavaScriptErrors();
    expect(Driver::query()->whereRelation('user', 'phone_e164', '+9647700000077')->sole()->invited_by_id)->toBe($inviter->id);
});

it('shows the office who waits for a reward, the list of rewards and the program', function (string $locale) {
    $driver = loyalDriver();
    $given = app(ChooseReward::class)($driver, $this->fuel, asDriver($driver));
    app(SettleReward::class)->give($given, Origin::staff($this->office));
    $second = loyalDriver('سائق تجريبي ثان المثال');
    $waiting = app(ChooseReward::class)($second, $this->fuel, asDriver($second));

    $this->actingAs($this->office);
    visit(route('filament.admin.language', $locale))->assertScript('document.documentElement.lang', $locale);
    $shoot = function (mixed $page, string $name) use ($locale): void {
        $page->assertNoJavaScriptErrors()->screenshot(true, "{$name}-{$locale}-desktop");
        $page->resize(390, 844)->wait(0.6)->assertScript('document.documentElement.scrollWidth <= innerWidth', true)->screenshot(true, "{$name}-{$locale}-mobile");
    };
    $shoot(visit(LoyaltyRequestResource::getUrl())->resize(1440, 900)->wait(1.5)->assertSee($second->full_name)->assertDontSee($driver->full_name), 'admin-reward-requests');
    $shoot(visit(LoyaltyRewardResource::getUrl())->resize(1440, 900)->wait(1)->assertSee($this->fuel->name($locale)), 'admin-rewards');
    $shoot(visit(ManageLoyaltySettings::getUrl())->resize(1440, 900)->wait(1), 'admin-loyalty-program');
    // The tab loads when it comes into view.
    $page = visit(DriverResource::getUrl('view', ['record' => $second]).'?relation=1')->resize(1440, 900)->wait(1);
    $page->script('window.scrollTo(0, document.body.scrollHeight)');
    $shoot($page->wait(1.5)->assertSee(__('loyalty.fields.balance', locale: $locale)), 'admin-driver-points');
    expect($waiting->refresh()->status)->toBe(RewardStatus::Requested);
})->with(['ar', 'en']);
