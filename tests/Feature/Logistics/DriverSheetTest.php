<?php

use App\Drivers\DriverSheet;
use App\Enums\DriverStatus;
use App\Enums\OrganizationType;
use App\Enums\ShipmentStatus;
use App\Enums\TruckOwnership;
use App\Filament\Resources\Drivers\Pages\ListDrivers;
use App\Filament\Resources\Loads\Pages\ViewLoad;
use App\Filament\Resources\Orders\Pages\ViewOrder;
use App\Livewire\Account\Groups;
use App\Models\Driver;
use App\Models\Load;
use App\Models\Order;
use App\Models\Organization;
use App\Models\Page;
use App\Models\Shipment;
use App\Models\Site;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;
use Tests\Support\Spreadsheet;

/** A driver whose whole form is in the file. Every value is invented. */
function driverWithSheet(string $name = 'سائق تجريبي أول المثال'): Driver
{
    $driver = Driver::factory()->complete(DriverStatus::Approved)->create(['full_name' => $name, 'birth_place' => 'بغداد']);
    $driver->vehicle->update(['plate_number' => '0'.$driver->id.'77', 'plate_letter' => 'ب', 'plate_region_code' => '22', 'colour' => 'أبيض', 'model_year' => 2015, 'chassis_no' => 'TESTCHASSIS'.$driver->id]);
    $driver->privateDetails()->first()->update([
        'neighbourhood' => '1 / 2 / 3', 'national_id_issuer' => 'جهة تجريبية', 'civil_register' => '10 / 20', 'mother_name' => 'أم تجريبية', 'wife_name' => 'زوجة تجريبية',
        'ration_card_no' => '0012345', 'residence_address' => 'سكن تجريبي', 'residence_card_no' => '0098', 'residence_card_issuer' => 'مكتب تجريبي', 'form_phone' => '07700000009',
    ]);

    return $driver->refresh();
}

/** @return list<list<mixed>> the rows of the file the page just gave */
function sheetFrom(Testable $page): array
{
    $page->assertHasNoFormErrors()->assertFileDownloaded();

    return Spreadsheet::rows(base64_decode($page->effects['download']['content']));
}

beforeEach(function () {
    $this->refreshApplicationWithLocale('ar');
    Filament::setCurrentPanel(Filament::getPanel('admin'));
    $this->travelTo('2027-03-10 09:00:00');
    $this->user = staff('admin');
    $this->user->forceFill(['app_authentication_secret' => 'JBSWY3DPEHPK3PXP'])->save();
    $this->actingAs($this->user);
    $this->order = Order::factory()->create(['merchant_id' => Organization::factory()->create(['name' => 'تاجر تجريبي'])]);
    $this->trip = fn (Driver $driver, ShipmentStatus $status = ShipmentStatus::Assigned): Shipment => Shipment::factory()->driven($status, $driver)->create(['order_id' => $this->order->id]);
});

it('gives the factory a row for each driver, with the whole form and the company they load for', function () {
    $driver = driverWithSheet();
    ($this->trip)($driver);
    ($this->trip)(driverWithSheet('سائق تجريبي ثانٍ المثال'));

    $rows = sheetFrom(Livewire::test(ViewOrder::class, ['record' => $this->order->id])->callAction('driver_sheet'));

    expect($rows)->toHaveCount(3)
        ->and($rows[0])->toBe(['ت', 'الشركة التي يحمّل لها', ...array_values(DriverSheet::columns('ar'))])
        ->and($rows[1])->toBe([1, 'تاجر تجريبي', $driver->full_name, '1985-05-05', 'بغداد', 'بغداد', '1 / 2 / 3', 'عنوان تجريبي', '0012345', $driver->privateDetails->national_id, 'جهة تجريبية', '10 / 20',
            'أم تجريبية', 'زوجة تجريبية', $driver->vehicle->plate_number, 'ب', '22', 'Volvo', 'أبيض', '2015', $driver->full_name, $driver->vehicle->chassis_no, $driver->vehicle->registration_no,
            '2028-03-10', '07700000009', 'سكن تجريبي', '0098', 'مكتب تجريبي'])
        ->and($rows[2][0])->toBe(2)->and($rows[2][1])->toBe('تاجر تجريبي');
});

it('has a column for every row of the paper form that we read', function () {
    preg_match('/class DriverForm\(Paper\):(.*?)\nclass /s', (string) file_get_contents(base_path('reader/sarh_reader/papers.py')), $form);
    preg_match_all('/^    (\w+): /m', $form[1], $rows);

    expect(DriverSheet::FORM)->toBe($rows[1]);
    foreach (['ar', 'en'] as $locale) {
        expect(DriverSheet::columns($locale))->each->not->toContain('driver_sheet.');
    }
});

it('lets staff name another company, leave columns out, and choose the drivers', function () {
    [$first, $second] = [driverWithSheet(), driverWithSheet('سائق آخر المثال')];
    ($this->trip)($first);
    ($this->trip)($second);

    $rows = sheetFrom(Livewire::test(ViewOrder::class, ['record' => $this->order->id])
        ->callAction('driver_sheet', ['company' => 'شركة أخرى', 'drivers' => [$second->id], 'columns' => ['national_id', 'full_name']]));

    // In the order of the form, however they were ticked.
    expect($rows)->toBe([['ت', 'الشركة التي يحمّل لها', 'الاسم الرباعي واللقب', 'رقم البطاقة الموحدة'], [1, 'شركة أخرى', $second->full_name, $second->privateDetails->national_id]]);
});

it('ticks the drivers who have not loaded yet, and never lets in a driver of another order', function () {
    [$coming, $gone, $cancelled, $stranger] = [driverWithSheet(), driverWithSheet(), driverWithSheet(), driverWithSheet()];
    ($this->trip)($coming);
    ($this->trip)($gone, ShipmentStatus::InTransit);
    ($this->trip)($cancelled, ShipmentStatus::Cancelled);
    $page = Livewire::test(ViewOrder::class, ['record' => $this->order->id])->mountAction('driver_sheet');

    expect(array_map(intval(...), $page->instance()->mountedActions[0]['data']['drivers']))->toBe([$coming->id]);
    $page->assertMountedActionModalSee(__('driver_sheet.loaded'));

    Livewire::test(ViewOrder::class, ['record' => $this->order->id])->callAction('driver_sheet', ['drivers' => [$coming->id, $stranger->id]])->assertHasFormErrors();
});

it('lists a driver once who drives twice for the order', function () {
    $driver = driverWithSheet();
    ($this->trip)($driver, ShipmentStatus::Closed);
    ($this->trip)($driver);

    expect(sheetFrom(Livewire::test(ViewOrder::class, ['record' => $this->order->id])->callAction('driver_sheet')))->toHaveCount(2);
});

it('makes the file for a load, also one of our own without an order', function () {
    $load = Load::factory()->create(['order_id' => null, 'opened_at' => now(), 'status' => 'open']);
    $driver = driverWithSheet();
    Shipment::factory()->driven(ShipmentStatus::Assigned, $driver)->create(['load_id' => $load->id]);
    $page = fn (): Testable => Livewire::test(ViewLoad::class, ['record' => $load->id]);

    $page()->callAction('driver_sheet')->assertHasFormErrors(['company' => 'required']);
    expect(sheetFrom($page()->callAction('driver_sheet', ['company' => 'شركة تجريبية']))[1])->toContain('شركة تجريبية', $driver->full_name);
});

it('makes the file for drivers ticked in the list', function () {
    $drivers = [driverWithSheet('سائق أ'), driverWithSheet('سائق ب')];
    driverWithSheet('سائق ج');

    $rows = sheetFrom(Livewire::test(ListDrivers::class)->selectTableRecords($drivers)
        ->callAction(TestAction::make('driver_sheet')->table()->bulk(), ['company' => 'شركة تجريبية']));

    expect(array_column($rows, 2))->toBe(['الاسم الرباعي واللقب', 'سائق أ', 'سائق ب']);
});

it('says which rows of the form are empty before the file goes out', function () {
    $driver = driverWithSheet();
    $driver->privateDetails->update(['wife_name' => null]);
    expect(DriverSheet::gaps($driver->refresh()))->toBe([]);

    $driver->privateDetails->update(['ration_card_no' => null, 'mother_name' => null]);
    ($this->trip)($driver->refresh());
    expect(DriverSheet::gaps($driver))->toBe(['ration_card_no', 'mother_name']);

    app()->setLocale('ar');
    Livewire::test(ViewOrder::class, ['record' => $this->order->id])->mountAction('driver_sheet')->assertMountedActionModalSee('ناقص: رقم البطاقة التموينية، اسم الأم الثلاثي');
});

it('names the owner of the truck, whoever it is', function () {
    $driver = driverWithSheet();

    expect(DriverSheet::row($driver, ['owner_name']))->toBe([$driver->full_name]);
    $driver->vehicle->update(['ownership' => TruckOwnership::Other, 'owner_name' => 'مالك تجريبي']);
    expect(DriverSheet::row($driver->refresh(), ['owner_name']))->toBe(['مالك تجريبي']);
    $driver->update(['organization_id' => Organization::factory()->create(['type' => 'carrier', 'name' => 'شركة نقل تجريبية'])->id]);
    $driver->vehicle->update(['ownership' => TruckOwnership::Company]);
    expect(DriverSheet::row($driver->refresh(), ['owner_name']))->toBe(['شركة نقل تجريبية']);
});

it('is only for staff who may see ID numbers, and logs every driver in it without their details', function () {
    $driver = driverWithSheet();
    ($this->trip)($driver);
    sheetFrom(Livewire::test(ViewOrder::class, ['record' => $this->order->id])->callAction('driver_sheet'));
    $log = Activity::query()->where('event', 'exported_private')->sole();

    expect($log->subject_id)->toBe($driver->id)->and($log->causer_id)->toBe($this->user->id)
        ->and(json_encode($log->toArray(), JSON_UNESCAPED_UNICODE))->toContain('تاجر تجريبي')->not->toContain($driver->privateDetails->national_id, 'أم تجريبية');

    $sales = staff('sales');
    $sales->forceFill(['app_authentication_secret' => 'JBSWY3DPEHPK3PXP'])->save();
    $this->actingAs($sales);
    Livewire::test(ViewOrder::class, ['record' => $this->order->id])->assertActionHidden('driver_sheet');
    Livewire::test(ListDrivers::class)->assertActionHidden(TestAction::make('driver_sheet')->table()->bulk());
});

it('never writes what people typed as a formula', function () {
    ($this->trip)(driverWithSheet('=HYPERLINK("http://example.test")'));

    expect(sheetFrom(Livewire::test(ViewOrder::class, ['record' => $this->order->id])->callAction('driver_sheet'))[1][2])->toBe('=HYPERLINK("http://example.test")');
});

it('tells drivers in the privacy text what the factory gets', function () {
    $body = Page::query()->where('slug', 'privacy')->firstOrFail()->blocks->pluck('data.body');

    expect($body->pluck('ar')->implode(' '))->toContain('التصريح الأمني')->and($body->pluck('en')->implode(' '))->toContain('security permit');
});

// The factory's own page.

/** @return array{0: Organization, 1: Site} a factory with an account, and where it loads our trucks */
function factoryWithSite(): array
{
    $factory = Organization::factory()->create(['type' => OrganizationType::Manufacturer]);

    return [$factory, Site::factory()->create(['organization_id' => $factory->id])];
}

it('shows a factory each order with its company and drivers, and gives it their file', function () {
    openPhoneLogin();
    [$factory, $site] = factoryWithSite();
    $second = Order::factory()->create(['merchant_id' => Organization::factory()->create(['name' => 'تاجر ثانٍ'])]);
    $ours = Shipment::factory()->driven(ShipmentStatus::Assigned, driverWithSheet('سائق مخزوننا'))->create(['loading_site_id' => $site->id]);
    ($this->trip)($first = driverWithSheet())->update(['loading_site_id' => $site->id]);
    Shipment::factory()->driven(ShipmentStatus::AtLoading, driverWithSheet('سائق التاجر الثاني'))->create(['loading_site_id' => $site->id, 'order_id' => $second->id]);
    $user = asPartner($factory);

    $this->get(route('account.page', [$factory, 'groups']))->assertOk()
        ->assertSeeInOrder([config('sarh.legal_name.ar'), 'سائق مخزوننا', 'تاجر تجريبي', $first->full_name, 'تاجر ثانٍ', 'سائق التاجر الثاني'])
        ->assertDontSee($first->privateDetails->national_id)->assertDontSee($first->user->phone_e164);

    $page = fn (): Testable => Livewire::test(Groups::class, ['company' => $factory]);
    $rows = Spreadsheet::rows(base64_decode($page()->call('download', $this->order->id)->assertFileDownloaded()->effects['download']['content']));
    expect($rows)->toHaveCount(2)->and($rows[0])->toHaveCount(28)->and($rows[1])->toContain('تاجر تجريبي', $first->full_name, $first->privateDetails->national_id, 'أم تجريبية')
        ->and(Activity::query()->where('event', 'exported_private')->sole()->causer_id)->toBe($user->id);

    $rows = Spreadsheet::rows(base64_decode($page()->call('download', 0)->effects['download']['content']));
    expect($rows)->toHaveCount(2)->and($rows[1])->toContain(config('sarh.legal_name.ar'), $ours->driver->full_name);
});

it('never gives a factory the drivers of another one, or those who have loaded or gave up', function () {
    openPhoneLogin();
    [[$factory, $site], [, $elsewhere]] = [factoryWithSite(), factoryWithSite()];
    foreach ([[$elsewhere, ShipmentStatus::Assigned, 'سائق مصنع آخر'], [$site, ShipmentStatus::InTransit, 'سائق في الطريق'], [$site, ShipmentStatus::Cancelled, 'سائق ملغى']] as [$at, $status, $name]) {
        ($this->trip)(driverWithSheet($name), $status)->update(['loading_site_id' => $at->id]);
    }
    asPartner($factory);
    $page = Livewire::test(Groups::class, ['company' => $factory])->assertSee(__('partners.groups.none'))
        ->assertDontSee('سائق مصنع آخر')->assertDontSee('سائق في الطريق')->assertDontSee('سائق ملغى');

    // The number of the order is no way in either.
    $page->call('download', $this->order->id)->assertNoFileDownloaded()->assertDispatched('toast', type: 'info', message: __('partners.groups.gone'));
    ($this->trip)(driverWithSheet('سائق قادم'))->update(['loading_site_id' => $site->id]);
    expect(Spreadsheet::rows(base64_decode($page->call('download', $this->order->id)->assertFileDownloaded()->effects['download']['content'])))->toHaveCount(2)
        ->and(Activity::query()->where('event', 'exported_private')->count())->toBe(1);
});

it('keeps the page from everyone but the factory\'s own people', function () {
    openPhoneLogin();
    [$factory] = factoryWithSite();
    asPartner($this->order->merchant);

    $this->get(route('account.page', [$factory, 'groups']))->assertNotFound();
    $this->get(route('account.page', [$this->order->merchant, 'groups']))->assertNotFound();
    Livewire::test(Groups::class, ['company' => $factory])->assertForbidden();
    Livewire::test(Groups::class, ['company' => $this->order->merchant])->assertForbidden();
});
