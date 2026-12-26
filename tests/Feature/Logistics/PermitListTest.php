<?php

use App\Drivers\DriverSheet;
use App\Enums\Axis;
use App\Enums\DriverStatus;
use App\Enums\OrganizationType;
use App\Enums\PermitStatus;
use App\Enums\Refusal;
use App\Enums\ShipmentStatus;
use App\Enums\SiteType;
use App\Enums\TrucksBy;
use App\Filament\Resources\PermitLists\Pages\CreatePermitList;
use App\Filament\Resources\PermitLists\Pages\ViewPermitList;
use App\Filament\Resources\PermitLists\RelationManagers\NamesRelationManager;
use App\Livewire\Account\Groups;
use App\Livewire\Account\Permits as PermitsPage;
use App\Livewire\Account\Truck;
use App\Loads\AcceptLoad;
use App\Loads\CompanyBoard;
use App\Loads\Eligibility;
use App\Loads\LoadBoard;
use App\Loads\LoadDrivers;
use App\Loyalty\AwardTrip;
use App\Models\Driver;
use App\Models\Load;
use App\Models\LoyaltyEntry;
use App\Models\Order;
use App\Models\Organization;
use App\Models\PermitList;
use App\Models\Shipment;
use App\Models\Site;
use App\Permits\AddNames;
use App\Permits\RunPermit;
use App\Shipments\Pay\ChangeFee;
use App\Shipments\StartShipment;
use App\Support\Origin;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\XLSX\Writer;
use Spatie\Activitylog\Models\Activity;
use Tests\Support\Spreadsheet;

/** One driver as a trader writes them. Every value is invented. */
function formRow(int $n, array $change = []): array
{
    return [
        'الاسم الرباعي' => "سائق تجريبي رقم {$n}", 'تاريخ الميلاد' => '5/5/1985', 'المحافظة' => 'البصرة', 'العنوان' => 'عنوان تجريبي', 'رقم الهوية' => str_pad((string) $n, 12, '1', STR_PAD_LEFT),
        'رقم السيارة' => (string) (4000 + $n), 'الحرف' => 'ب', 'العائدية' => '22', 'نوع السيارة' => 'Volvo', 'رقم السنوية' => "S{$n}", 'نفاذ السنوية' => '2028-01-01', 'رقم الموبايل' => '0770000'.str_pad((string) $n, 4, '0', STR_PAD_LEFT),
        'ملاحظات' => 'x', ...$change,
    ];
}

/** @param list<array<string, mixed>> $rows */
function traderFile(array $rows): UploadedFile
{
    return UploadedFile::fake()->createWithContent('drivers.xlsx', (string) file_get_contents(traderPath($rows)));
}

/** @param list<array<string, mixed>> $rows */
function traderPath(array $rows): string
{
    $path = tempnam(sys_get_temp_dir(), 'form').'.xlsx';
    $writer = new Writer;
    $writer->openToFile($path);
    $writer->addRow(Row::fromValues(['استمارات السواق']));
    $writer->addRow(Row::fromValues(array_keys($rows[0])));
    foreach ($rows as $row) {
        $writer->addRow(Row::fromValues(array_values($row)));
    }
    $writer->addRow(Row::fromValues(['', '', 'المجموع']));
    $writer->close();

    return $path;
}

beforeEach(function () {
    $this->refreshApplicationWithLocale('ar');
    Filament::setCurrentPanel(Filament::getPanel('admin'));
    openPhoneLogin();
    $this->travelTo('2027-03-10 09:00:00');
    $this->user = staff('admin');
    $this->user->forceFill(['app_authentication_secret' => 'JBSWY3DPEHPK3PXP'])->save();
    $this->actingAs($this->user);

    $this->trader = Organization::factory()->create(['name' => 'تاجر تجريبي']);
    $this->factory = Organization::factory()->create(['type' => OrganizationType::Manufacturer, 'name' => 'مصنع تجريبي']);
    $this->plant = Site::factory()->create(['organization_id' => $this->factory->id, 'needs_permit' => true]);
    $this->jordan = Site::factory()->create(['type' => SiteType::Customer, 'country_iso3' => 'JOR']);
    $this->syria = Site::factory()->create(['type' => SiteType::Customer, 'country_iso3' => 'SYR']);
    $this->list = fn (Axis $axis = Axis::Jordan, ?Organization $of = null, ?Site $at = null): PermitList => PermitList::query()->create([
        'merchant_id' => ($of ?? $this->trader)->id, 'loading_site_id' => ($at ?? $this->plant)->id, 'axis' => $axis,
    ]);
    /** An approved برقية with these drivers. */
    $this->permit = function (array $drivers, Axis $axis = Axis::Jordan, ?Organization $of = null, ?string $until = null): PermitList {
        $list = ($this->list)($axis, $of);
        app(AddNames::class)->fromDrivers($list, Driver::query()->findMany(array_map(fn (Driver $driver): int => $driver->id, $drivers)));
        app(RunPermit::class)->send($list);

        return app(RunPermit::class)->approve($list, $until);
    };
    /** An open load of an order of the trader. */
    $this->load = function (?Site $to = null, TrucksBy $by = TrucksBy::Trader, array $with = []): Load {
        $order = Order::factory()->create(['merchant_id' => $this->trader->id, 'loading_site_id' => $this->plant->id, 'destination_site_id' => ($to ?? $this->jordan)->id, 'trucks_by' => $by]);

        return Load::factory()->open()->create(['order_id' => $order->id, 'product_id' => $order->product_id, 'loading_site_id' => $this->plant->id, 'destination_site_id' => $order->destination_site_id, 'trucks_needed' => 5,
            'loading_from' => '2027-03-12', 'loading_to' => '2027-03-20', ...$with]);
    };
    $this->driver = fn (): Driver => Driver::factory()->complete(DriverStatus::Approved)->create(['is_available' => true]);
    $this->why = fn (Driver $driver, Load $load): ?Refusal => Eligibility::refusal($driver->refresh(), $load, asDriver($driver))?->reason;
});

/** Livewire tidies away uploads that look a day old, so files are sent at the real time. */
it('reads the file a trader sends into a برقية, whatever its headings, and makes a month of it', function () {
    $this->travelBack();
    $month = now((string) config('sarh.display_timezone'))->addMonthNoOverflow()->toDateString();
    Livewire::test(CreatePermitList::class)->fillForm([
        'merchant_id' => $this->trader->id, 'loading_site_id' => $this->plant->id, 'axis' => Axis::Jordan->value,
        'file' => [traderFile([formRow(1), formRow(2, ['رقم السيارة' => '٥٠٠٢ أ ٢١', 'الحرف' => '', 'العائدية' => '']), formRow(1), formRow(3, ['رقم الهوية' => '', 'رقم الموبايل' => '12'])])],
    ])->call('create')->assertHasNoFormErrors()->assertNotified('أُضيف 3، ومكرر 1');

    $list = PermitList::query()->sole();
    [$one, $two, $three] = $list->names()->orderBy('id')->get()->all();

    expect($list->reference)->toStartWith('BR-')->and($list->status)->toBe(PermitStatus::Draft)->and($list->created_by)->toBe($this->user->id)
        ->and($one->details)->toMatchArray(['full_name' => 'سائق تجريبي رقم 1', 'birth_date' => '1985-05-05', 'national_id' => '111111111111', 'plate_number' => '4001', 'phone' => '07700000001'])
        ->and($one->gaps())->toBe([])
        ->and($two->details)->toMatchArray(['plate_number' => '5002', 'plate_letter' => 'أ', 'plate_region_code' => '21'])
        ->and($three->gaps())->toBe(['national_id', 'phone'])
        // Nothing of it can be read in the database.
        ->and(DB::table('permit_names')->value('details'))->not->toContain('111111111111');

    app(RunPermit::class)->send($list);
    Livewire::test(ViewPermitList::class, ['record' => $list->id])->mountAction('approve')->assertActionDataSet(['ends_on' => $month])->callMountedAction()->assertHasNoFormErrors();
    expect($list->refresh()->ends_on->toDateString())->toBe($month)->and($list->status)->toBe(PermitStatus::Approved);
});

it('opens a file for drivers who are new to us when the permit is given, and says why not for the others', function () {
    $list = ($this->list)();
    app(AddNames::class)->fromFile($list, traderPath([formRow(1), formRow(2, ['المحافظة' => '']), formRow(3, ['رقم الهوية' => '']), formRow(4, ['رقم الموبايل' => '12']), formRow(5, ['رقم الموبايل' => '07700000001'])]));
    expect(Driver::query()->count())->toBe(0);
    app(RunPermit::class)->send($list);
    app(RunPermit::class)->approve($list);

    $driver = Driver::query()->sole();
    expect($driver->full_name)->toBe('سائق تجريبي رقم 1')->and($driver->status)->toBe(DriverStatus::Approved)->and($driver->via_trader)->toBeTrue()
        ->and($driver->user->phone_e164)->toBe('+9647700000001')->and($driver->vehicle->plate_number)->toBe('4001')->and($driver->destinations())->toEqualCanonicalizing(['IRQ', 'JOR'])
        ->and($list->names()->orderBy('id')->pluck('problem')->all())->toBe([null, 'details:governorate', 'national_id', 'phone', 'phone_used']);

    // Staff correct what the trader left out, and the driver has a file at once.
    Livewire::test(NamesRelationManager::class, ['ownerRecord' => $list, 'pageClass' => ViewPermitList::class])
        ->assertSee('لم يُفتح له ملف. صحّح: المحافظة')
        ->callAction(TestAction::make('correct')->table($list->names()->where('problem', 'like', 'details%')->sole()), ['governorate' => 'البصرة'])->assertHasNoFormErrors();
    expect(Driver::query()->count())->toBe(2);

    // Asking twice changes nothing.
    app(RunPermit::class)->approve($list, '2027-04-15');
    expect(Driver::query()->count())->toBe(2)->and($list->refresh()->ends_on->toDateString())->toBe('2027-04-15');
});

it('says what is wrong with a file that is not one of drivers', function () {
    $this->travelBack();
    $list = ($this->list)();

    Livewire::test(ViewPermitList::class, ['record' => $list->id])->callAction('import', ['file' => [traderFile([['رقم البوجر' => '1', 'الوزن' => '2']])]])
        ->assertNotified('لم نجد أعمدة استمارة السائق في الملف. يلزم عمود للاسم وعمودان آخران على الأقل، مثل رقم الهوية ورقم السيارة.');
    Livewire::test(ViewPermitList::class, ['record' => $list->id])->callAction('import', ['file' => [UploadedFile::fake()->createWithContent('x.xlsx', 'no')]])->assertNotified();

    expect($list->names()->count())->toBe(0);
});

it('takes a file of ours back with every row of the form', function () {
    $driver = ($this->driver)();
    $list = ($this->list)();
    app(AddNames::class)->fromDrivers($list, Driver::query()->whereKey($driver->id)->get());
    $page = Livewire::test(ViewPermitList::class, ['record' => $list->id])->callAction('download')->assertFileDownloaded();
    $path = tempnam(sys_get_temp_dir(), 'ours').'.xlsx';
    file_put_contents($path, $content = base64_decode($page->effects['download']['content']));
    $again = ($this->list)(Axis::Syria);

    expect(app(AddNames::class)->fromFile($again, $path))->toBe(['added' => 1, 'repeated' => 0])
        ->and($again->names()->sole()->details)->toEqual($list->names()->sole()->details)
        ->and(Spreadsheet::rows($content)[0])->toBe(['ت', 'الشركة التي يحمّل لها', ...array_values(DriverSheet::columns('ar'))])
        ->and(Spreadsheet::rows($content)[1][1])->toBe('تاجر تجريبي')
        ->and(Activity::query()->where('event', 'exported_private')->where('log_name', 'permits')->sole()->causer_id)->toBe($this->user->id);
});

it('lets a driver load only on an axis where the name is in a current برقية', function () {
    $driver = ($this->driver)();
    $toJordan = ($this->load)();
    $toSyria = ($this->load)($this->syria);
    expect(($this->why)($driver, $toJordan))->toBe(Refusal::NoPermit);

    ($this->permit)([$driver]);
    expect(($this->why)($driver, $toJordan))->toBeNull()->and(($this->why)($driver, $toSyria))->toBe(Refusal::NoPermit)
        ->and(LoadBoard::for($driver)->modelKeys())->toBe([$toJordan->id])->and(LoadBoard::find($driver, $toSyria->id))->toBeNull();

    // In both lists now: either way, but after the trip they are on.
    ($this->permit)([$driver], Axis::Syria);
    expect(($this->why)($driver, $toSyria))->toBeNull()->and(LoadBoard::for($driver))->toHaveCount(2);
    app(AcceptLoad::class)($toJordan, $driver, asDriver($driver));
    expect(($this->why)($driver, $toSyria))->toBe(Refusal::Busy);
    Shipment::query()->sole()->update(['status' => ShipmentStatus::Closed]);
    expect(($this->why)($driver, $toSyria))->toBeNull();
});

it('counts a برقية for its month, its factory and its trader', function () {
    $driver = ($this->driver)();
    $load = ($this->load)();
    ($this->permit)([$driver], until: '2027-03-19');
    // The truck may come until the 20th.
    expect(($this->why)($driver, $load))->toBe(Refusal::NoPermit)->and(LoadBoard::for($driver))->toBeEmpty();

    $list = PermitList::query()->sole();
    app(RunPermit::class)->approve($list, '2027-03-20');
    expect(($this->why)($driver, $load))->toBeNull()->and(LoadBoard::for($driver))->toHaveCount(1);

    app(RunPermit::class)->refuseName($list->names()->sole());
    expect(($this->why)($driver, $load))->toBe(Refusal::NoPermit);
    app(RunPermit::class)->refuseName($list->names()->sole(), false);
    app(RunPermit::class)->end($list);
    expect(($this->why)($driver, $load))->toBe(Refusal::NoPermit);

    // The same driver with another trader on the same axis is allowed, but it is that trader's permit.
    ($this->permit)([$driver], of: Organization::factory()->create());
    expect(($this->why)($driver, $load))->toBe(Refusal::NoPermit);
    ($this->permit)([$driver]);
    expect(($this->why)($driver, $load))->toBeNull();

    $this->travelTo('2027-04-11 09:00:00');
    $load->update(['loading_from' => '2027-04-11', 'loading_to' => '2027-04-12']);
    expect(PermitList::query()->current()->count())->toBe(0)->and(($this->why)($driver, $load))->toBe(Refusal::NoPermit);
});

it('also stops our staff, on a load and on a truck arranged by phone', function () {
    $driver = ($this->driver)();
    $load = ($this->load)(by: TrucksBy::Us);
    $staff = Origin::staff($this->user);
    $plan = fn () => app(StartShipment::class)->plan([...$load->only(['order_id', 'product_id', 'loading_site_id', 'destination_site_id']), 'planned_kg' => 30000, 'planned_loading_on' => '2027-03-12'], $driver->refresh(), $staff);

    expect(refusal(fn () => app(AcceptLoad::class)($load, $driver, $staff)))->toBe(Refusal::NoPermit)->and(refusal($plan))->toBe(Refusal::NoPermit);
    ($this->permit)([$driver]);
    expect($plan()->driver_id)->toBe($driver->id);
});

it('asks for no permit where the factory needs none', function () {
    $this->plant->update(['needs_permit' => false]);
    $driver = ($this->driver)();
    $driver->update(['carries' => []]);
    $ours = ($this->load)(by: TrucksBy::Us);
    $driver->products()->sync([$ours->product_id]);
    $driver->syncDestinations(['JOR']);

    expect(($this->why)($driver, $ours))->toBeNull()->and(LoadBoard::for($driver)->modelKeys())->toBe([$ours->id]);
});

it('offers a trader\'s trucks to the drivers of the برقية only, who need not choose the product or the country', function () {
    [$listed, $other] = [($this->driver)(), ($this->driver)()];
    $load = ($this->load)();
    $listed->update(['carries' => []]);
    $listed->products()->sync([]);
    $listed->syncDestinations(['IRQ']);
    $other->products()->sync([$load->product_id]);
    ($this->permit)([$listed]);
    $carrier = Organization::factory()->create(['type' => OrganizationType::Carrier]);

    expect(LoadDrivers::of($load->fresh())->pluck('id')->all())->toBe([$listed->id])
        ->and(LoadBoard::for($listed->refresh())->modelKeys())->toBe([$load->id])
        ->and(LoadBoard::for($other->refresh()))->toBeEmpty()->and(LoadBoard::find($other, $load->id))->toBeNull()
        ->and(CompanyBoard::loads($carrier))->toBeEmpty();
});

it('keeps a driver who came with a trader from our own loads until staff make them ours', function () {
    $this->plant->update(['needs_permit' => false]);
    $driver = ($this->driver)();
    $driver->forceFill(['via_trader' => true])->save();
    $ours = ($this->load)(by: TrucksBy::Us);
    $driver->products()->sync([$ours->product_id]);
    $driver->syncDestinations(['JOR']);

    expect(($this->why)($driver, $ours))->toBe(Refusal::NoPermit)->and(LoadBoard::for($driver))->toBeEmpty();
    $driver->forceFill(['via_trader' => false])->save();
    expect(($this->why)($driver, $ours))->toBeNull()->and(LoadBoard::for($driver))->toHaveCount(1);
});

it('has no fee and no points for a trader\'s own trucks, and shows the trader who drives', function () {
    loyaltyProgram();
    $driver = ($this->driver)();
    $load = ($this->load)(with: ['driver_fee' => '500']);
    ($this->permit)([$driver]);
    expect($load->refresh()->driver_fee)->toBeNull();
    app(AcceptLoad::class)($load, $driver, asDriver($driver));
    $trip = Shipment::query()->sole();
    expect($trip->driver_fee)->toBeNull()->and($trip->order_id)->toBe($load->order_id)
        ->and(refusal(fn () => app(ChangeFee::class)($trip, '100', 'USD', Origin::staff($this->user), 'x')))->toBe(Refusal::TraderPays);

    // The factory sees those who took the load, for that order.
    asPartner($this->factory);
    Livewire::test(Groups::class, ['company' => $this->factory])->assertSee('تاجر تجريبي')->assertSee($driver->full_name);

    asPartner($this->trader);
    Livewire::test(Truck::class, ['company' => $this->trader, 'tracking' => $trip->tracking_no])->assertSee($driver->full_name);

    $trip->update(['status' => ShipmentStatus::Closed]);
    app(AwardTrip::class)($trip->refresh());
    expect(LoyaltyEntry::query()->count())->toBe(0);
});

it('gives the factory each trader\'s برقية, its file, and the word that the permit was given', function () {
    $driver = ($this->driver)();
    $list = ($this->list)();
    app(AddNames::class)->fromDrivers($list, Driver::query()->whereKey($driver->id)->get());
    app(AddNames::class)->fromFile($list, traderPath([formRow(7)]));
    asPartner($this->factory);
    $page = Livewire::test(PermitsPage::class, ['company' => $this->factory])->assertSee('لا برقيات الآن');
    // A number typed into the browser opens nothing.
    $page->call('download', $list->id)->assertNoFileDownloaded()->call('approve', $list->id);
    expect($list->refresh()->status)->toBe(PermitStatus::Draft);

    app(RunPermit::class)->send($list);
    $page = Livewire::test(PermitsPage::class, ['company' => $this->factory])->assertSee('تاجر تجريبي')->assertSee('الأردن')->assertSee('بانتظار التصريح')->assertDontSee($driver->full_name)
        ->call('toggle', $list->id)->assertSee($driver->full_name)
        ->call('mark', $list->names()->where('full_name', 'سائق تجريبي رقم 7')->sole()->id, true)->call('approve', $list->id)->assertSee('نافذة');
    expect($list->refresh()->status)->toBe(PermitStatus::Approved)->and($list->ends_on->toDateString())->toBe('2027-04-10')->and(Driver::query()->count())->toBe(1);

    $rows = Spreadsheet::rows(base64_decode($page->call('download', $list->id)->assertFileDownloaded()->effects['download']['content']));
    expect($rows)->toHaveCount(2)->and($rows[1][2])->toBe($driver->full_name);

    // Another factory has none of it.
    $other = Organization::factory()->create(['type' => OrganizationType::Manufacturer]);
    asPartner($other);
    Livewire::test(PermitsPage::class, ['company' => $other])->assertDontSee('تاجر تجريبي')->call('download', $list->id)->assertNoFileDownloaded()
        ->call('mark', $list->names()->orderBy('id')->value('id'), true);
    expect($list->names()->whereNotNull('refused_at')->count())->toBe(1);
});

it('keeps the names as the factory has them, and starts the next month with the same', function () {
    $driver = ($this->driver)();
    $list = ($this->permit)([$driver]);
    $run = app(RunPermit::class);
    $all = Driver::query()->whereKey($driver->id)->get();

    expect(refusal(fn () => app(AddNames::class)->fromDrivers($list, $all)))->toBe(Refusal::PermitSent)
        ->and(refusal(fn () => $run->send($list)))->toBe(Refusal::PermitState)
        ->and(refusal(fn () => $run->send(($this->list)())))->toBe(Refusal::PermitEmpty)
        ->and(refusal(fn () => app(AddNames::class)->correct($list->names()->sole(), [...$list->names()->sole()->details, 'national_id' => '999999999999'])))->toBe(Refusal::PermitSent);

    $page = Livewire::test(ViewPermitList::class, ['record' => $list->id])->callAction('renew');
    $next = PermitList::query()->latest('id')->first();
    expect($next->status)->toBe(PermitStatus::Draft)->and($next->ends_on)->toBeNull()->and($next->axis)->toBe($list->axis)->and($next->merchant_id)->toBe($list->merchant_id)
        ->and($next->names()->sole()->national_id_hash)->toBe($list->names()->sole()->national_id_hash);
    $page->assertRedirect();
});

it('keeps ID numbers from staff who may not see them', function () {
    $list = ($this->permit)([($this->driver)()]);
    $sales = staff('sales');
    $sales->forceFill(['app_authentication_secret' => 'JBSWY3DPEHPK3PXP'])->save();
    $this->actingAs($sales);

    Livewire::test(ViewPermitList::class, ['record' => $list->id])->assertOk()->assertActionHidden('download')->assertActionHidden('end');
    Livewire::test(NamesRelationManager::class, ['ownerRecord' => $list, 'pageClass' => ViewPermitList::class])->assertActionHidden(TestAction::make('correct')->table($list->names()->sole()));
});
