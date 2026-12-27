<?php

/*
 * البرقيات (ADR 0030): in the admin, and on the factory's own page. Screenshots for docs/screenshots/step-34 land in
 * tests/Browser/Screenshots. Every name and number here is invented.
 */

use App\Enums\Axis;
use App\Enums\DriverStatus;
use App\Enums\OrganizationType;
use App\Filament\Resources\PermitLists\PermitListResource;
use App\Models\Driver;
use App\Models\Organization;
use App\Models\PermitList;
use App\Models\Site;
use App\Permits\AddNames;
use App\Permits\RunPermit;
use Illuminate\Database\Eloquent\Collection;

/** @return array{0: Organization, 1: PermitList, 2: PermitList} a factory, a list it has to submit, and one that is valid */
function twoPermits(): array
{
    $factory = Organization::factory()->create(['type' => OrganizationType::Manufacturer, 'name' => 'شركة المصافي التجريبية']);
    $site = Site::factory()->create(['organization_id' => $factory->id, 'name' => 'معمل بيجي التجريبي', 'city' => 'بيجي', 'needs_permit' => true]);
    $names = ['سائق تجريبي أول المثال', 'سائق تجريبي ثانٍ المثال', 'سائق تجريبي ثالث المثال', 'سائق تجريبي رابع المثال'];
    $drivers = new Collection(array_map(fn (string $name): Driver => Driver::factory()->complete(DriverStatus::Approved)->create(['full_name' => $name]), $names));
    $list = function (string $trader, Axis $axis) use ($site, $drivers): PermitList {
        $list = PermitList::query()->create(['merchant_id' => Organization::factory()->create(['name' => $trader])->id, 'loading_site_id' => $site->id, 'axis' => $axis]);
        app(AddNames::class)->fromDrivers($list, $drivers);

        return app(RunPermit::class)->send($list);
    };
    $valid = app(RunPermit::class)->approve($list('شركة تاجر تجريبي للتجارة العامة', Axis::Basra));

    return [$factory, $list('شركة طرق تجريبية', Axis::Jordan), $valid];
}

it('shows staff the برقيات and the names in one', function (string $locale) {
    [, $sent] = twoPermits();
    $name = $sent->names()->orderBy('id')->firstOrFail();
    $name->update(['details' => array_diff_key($name->details, ['national_id' => 1])]);
    $staff = staff('admin');
    $staff->forceFill(['app_authentication_secret' => 'JBSWY3DPEHPK3PXP', 'name' => 'Sarh Admin'])->save();
    $this->actingAs($staff);
    visit(route('filament.admin.language', $locale))->assertScript('document.documentElement.lang', $locale);

    foreach (['list' => PermitListResource::getUrl(), 'names' => PermitListResource::getUrl('view', ['record' => $sent]), 'new' => PermitListResource::getUrl('create')] as $shot => $url) {
        visit($url)->resize(1440, 1000)->wait(1.2)->assertNoJavaScriptErrors()->screenshot(false, "permits-{$shot}-{$locale}-desktop")
            ->resize(390, 844)->wait(0.5)->screenshot(false, "permits-{$shot}-{$locale}-mobile");
    }
})->with(['ar', 'en']);

it('lets a factory read a برقية, mark who got no permit, and say it was given', function (string $locale) {
    $this->refreshApplicationWithLocale($locale);
    openPhoneLogin();
    [$factory, $sent] = twoPermits();
    asPartner($factory);
    $page = visit("/{$locale}/account/{$factory->code}/permits")->resize(390, 844)->wait(0.8)->assertCount('[data-permit]', 2);
    $page->click("[data-permit='{$sent->reference}'] [data-names]")->wait(0.8)->assertCount('[data-name]', 4);
    partnerScreen($page, "factory-permits-{$locale}");
    $page->click('[data-name]:last-child [data-mark]')->wait(0.8)->assertNoJavaScriptErrors();

    expect($sent->names()->whereNotNull('refused_at')->count())->toBe(1);
})->with(['ar', 'en']);
