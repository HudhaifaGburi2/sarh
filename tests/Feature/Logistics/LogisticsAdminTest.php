<?php

use App\Drivers\Reading\DriverPapers;
use App\Drivers\ReviewDriver;
use App\Enums\DriverDocument;
use App\Enums\DriverStatus;
use App\Enums\Governorate;
use App\Enums\OrganizationType;
use App\Enums\PaymentMethod;
use App\Enums\ReadingStatus;
use App\Enums\ShipmentStatus;
use App\Enums\TruckBody;
use App\Enums\TruckOwnership;
use App\Events\DriverSubmitted;
use App\Filament\Resources\Drivers\DriverResource;
use App\Filament\Resources\Drivers\Pages\EditDriver;
use App\Filament\Resources\Drivers\Pages\ListDrivers;
use App\Filament\Resources\Drivers\Pages\ViewDriver;
use App\Filament\Resources\Orders\Pages\EditOrder;
use App\Filament\Resources\Organizations\OrganizationResource;
use App\Filament\Resources\Organizations\Pages\ManageOrganizations;
use App\Filament\Resources\Sites\Pages\ManageSites;
use App\Filament\Resources\Sites\SiteResource;
use App\Models\Driver;
use App\Models\Order;
use App\Models\Organization;
use App\Models\Product;
use App\Models\Site;
use App\Models\User;
use App\Models\Vehicle;
use App\Support\ShareLinks;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;

function logisticsAdmin(): User
{
    $user = staff('admin');
    $user->forceFill(['app_authentication_secret' => 'JBSWY3DPEHPK3PXP'])->save();

    return $user;
}

beforeEach(function () {
    Storage::fake(Driver::DISK);
    Filament::setCurrentPanel(Filament::getPanel('admin'));
});

it('opens for admins, read-only for sales, and not for editors or drivers', function () {
    $driver = Driver::factory()->complete()->create();
    $view = DriverResource::getUrl('view', ['record' => $driver]);
    $edit = DriverResource::getUrl('edit', ['record' => $driver]);
    $lists = [DriverResource::getUrl(), OrganizationResource::getUrl(), SiteResource::getUrl()];

    $this->actingAs(logisticsAdmin());
    foreach ([...$lists, $view, $edit] as $url) {
        $this->get($url)->assertOk();
    }
    expect(DriverResource::getNavigationBadge())->toBe('1');

    $this->actingAs(staff('sales'));
    foreach ([...$lists, $view] as $url) {
        $this->get($url)->assertOk();
    }
    $this->get($edit)->assertForbidden();
    Livewire::test(ViewDriver::class, ['record' => $driver->id])->assertActionHidden('approve')->assertActionHidden('private')->assertActionHidden('delete');

    foreach ([staff('editor'), $driver->user] as $user) {
        $this->actingAs($user);
        foreach ([...$lists, $view] as $url) {
            $this->get($url)->assertForbidden();
        }
    }
});

it('adds a driver by phone and fills in the file', function () {
    $this->actingAs($admin = logisticsAdmin());
    $admin->update(['phone_e164' => '+9647700000009']);
    $carrier = Organization::factory()->carrier()->create();

    Livewire::test(ListDrivers::class)
        ->callAction('add', ['full_name' => 'سائق جديد', 'phone' => '07700000009'])->assertHasFormErrors(['phone'])
        ->setActionData(['phone' => '0770 000 0010'])->callMountedAction()->assertHasNoFormErrors();
    $driver = Driver::sole();
    expect($driver->user->phone_e164)->toBe('+9647700000010')->and($driver->user->password)->toBeNull();

    $form = Livewire::test(EditDriver::class, ['record' => $driver->id])->fillForm([
        'organization_id' => $carrier->id, 'birth_date' => '1980-01-01', 'governorate' => 'basra', 'licence_expires_on' => now()->addYear()->format('Y-m-d'),
        'private' => ['national_id' => '123', 'licence_no' => 'TEST-9', 'address' => 'عنوان'],
        'vehicle' => ['plate_number' => '91234', 'plate_letter' => 'x', 'plate_region_code' => '14', 'ownership' => TruckOwnership::Company, 'make' => 'MAN', 'registration_no' => 'R1', 'registration_expires_on' => now()->addYear()->format('Y-m-d')],
        'countries' => ['IRQ', 'KWT'],
    ])->call('save')->assertHasFormErrors(['private.national_id']);
    $form->fillForm(['birth_date' => now()->subYears(5)->toDateString()])->call('save')->assertSee(__('driver.errors.age'))->assertDontSee('-18 years');
    $form->fillForm(['birth_date' => '1980-01-01']);
    $form->fillForm(['private' => ['national_id' => '100000000077', 'licence_no' => 'TEST-9', 'address' => 'عنوان']])->call('save')->assertHasNoFormErrors();

    $driver->refresh();
    expect($driver->vehicle->plate())->toBe('91234 · 14X')
        ->and($driver->vehicle->organization_id)->toBe($carrier->id)
        ->and($driver->destinations())->toBe(['IRQ', 'KWT'])
        ->and($driver->privateDetails->national_id)->toBe('100000000077');

    // Saved numbers never reach the form, and empty fields keep them.
    Livewire::test(EditDriver::class, ['record' => $driver->id])->assertDontSee('100000000077')->call('save')->assertHasNoFormErrors();
    expect($driver->privateDetails()->sole()->national_id)->toBe('100000000077');
});

it('takes numbers typed on an Arabic keyboard', function () {
    $this->actingAs(logisticsAdmin());

    Livewire::test(ListDrivers::class)->callAction('add', ['full_name' => 'سائق', 'phone' => '٠٧٧٠٠٠٠٠٠١١'])->assertHasNoFormErrors();
    $driver = Driver::sole();
    expect($driver->user->phone_e164)->toBe('+9647700000011');

    $edit = fn (Driver $driver) => Livewire::test(EditDriver::class, ['record' => $driver->id])->fillForm([
        'private' => ['national_id' => '١٠٠٠٠٠٠٠٠٠٨٨'],
        'vehicle' => ['plate_number' => '٩١٢٣٥', 'plate_letter' => 'x', 'plate_region_code' => '١٤', 'ownership' => 'driver', 'chassis_no' => 'ab١٢'],
    ])->call('save');
    $edit($driver)->assertHasNoFormErrors();
    $driver->refresh();
    expect($driver->vehicle->plate())->toBe('91235 · 14X')->and($driver->vehicle->chassis_no)->toBe('AB12')->and($driver->privateDetails->national_id)->toBe('100000000088');

    // The same plate in Arabic digits is still the same plate.
    $edit(Driver::factory()->create())->assertHasFormErrors(['vehicle.plate_number', 'private.national_id']);
});

it('still names the company of its drivers after it was deleted', function () {
    $this->actingAs(logisticsAdmin());
    $company = Organization::factory()->carrier()->create(['name' => 'شركة نقل حُذفت']);
    $driver = Driver::factory()->complete()->create(['organization_id' => $company->id]);
    $company->delete();

    $this->get(DriverResource::getUrl('view', ['record' => $driver]))->assertOk()->assertSee('شركة نقل حُذفت')->assertDontSee(__('logistics.fields.independent'));
});

it('restores a deleted company, which has no page until then', function () {
    $this->actingAs(logisticsAdmin());
    $company = tap(Organization::factory()->create())->delete();

    $list = Livewire::test(ManageOrganizations::class)->filterTable('trashed', false)->assertCanSeeTableRecords([$company]);
    expect($list->instance()->getTable()->getRecordUrl($company))->toBeNull();
    $list->callAction(TestAction::make('restore')->table($company));
    expect($company->refresh()->trashed())->toBeFalse();
});

it('saves a driver without a truck, and refuses a plate in use', function () {
    $this->actingAs(logisticsAdmin());
    $driver = Driver::factory()->create();
    $used = Vehicle::factory()->create();

    Livewire::test(EditDriver::class, ['record' => $driver->id])->call('save')->assertHasNoFormErrors();
    expect($driver->refresh()->vehicle_id)->toBeNull();
    Livewire::test(EditDriver::class, ['record' => $driver->id])
        ->fillForm(['vehicle' => ['plate_number' => $used->plate_number, 'plate_letter' => 'x', 'plate_region_code' => '11', 'ownership' => 'driver']])
        ->call('save')->assertHasFormErrors(['vehicle.plate_number']);
});

it('approves from the paper form alone, and says that the licence is missing', function () {
    $this->actingAs(logisticsAdmin());
    $driver = Driver::factory()->complete()->create(['licence_expires_on' => null]);

    Livewire::test(ViewDriver::class, ['record' => $driver->id])->assertSee(__('logistics.steps.licence'))
        ->mountAction('approve')->assertMountedActionModalSee(__('logistics.actions.approve_no_licence'))
        ->callMountedAction()->assertHasNoErrors();
    expect($driver->refresh()->status)->toBe(DriverStatus::Approved);
});

/** A driver who sent the form in the chat and said where they work. */
function driverWithForm(): Driver
{
    $driver = Driver::factory()->create(['full_name' => null, 'reading_consent_at' => now()]);
    $driver->syncDestinations(config('sarh.driver_countries'));
    driverPhoto($driver, DriverDocument::DriverForm);
    app(DriverPapers::class)->request($driver->load('media'), DriverDocument::DriverForm);

    return $driver->refresh();
}

it('says why a form was not read, and reads it again into the file', function () {
    $this->actingAs(logisticsAdmin());
    $reader = fakePaperReader();
    $reader->ready = false;
    $driver = driverWithForm();
    $page = Livewire::test(ViewDriver::class, ['record' => $driver->id])->assertSeeHtml('data-form-reading="failed"')
        ->assertSee(__('logistics.reading.why.not_set_up'))->assertSee(__('logistics.works.both'))
        ->assertDontSee(__('logistics.reading.check'));

    $reader->ready = true;
    $page->callAction(TestAction::make('readForm')->schemaComponent('form-reading'))->assertHasNoErrors()
        ->assertSeeHtml('data-form-reading="filled"')->assertSee('سائق تجريبي أول المثال')->assertSee('TEST0000000000001');
    expect(ReviewDriver::canApprove($driver->refresh()->load('vehicle', 'privateDetails')))->toBeTrue();

    // Approved: the copy of what was read is dropped.
    $page->callAction('approve')->assertHasNoErrors();
    expect($driver->refresh()->status)->toBe(DriverStatus::Approved)->and($driver->readings()->sole()->values)->toBeNull()
        ->and($driver->readings()->sole()->status)->toBe(ReadingStatus::Confirmed);
});

it('lets staff correct the doubtful rows beside the photo and fill the file', function () {
    $this->actingAs(logisticsAdmin());
    $reader = fakePaperReader();
    $reader->change = ['national_id' => '10000000001', 'registration_expires_on' => '31 / 2 / 2030'];
    $reader->problems = ['national_id' => 'check', 'registration_expires_on' => 'check'];
    $driver = driverWithForm();
    $action = TestAction::make('checkForm')->schemaComponent('form-reading');

    $page = Livewire::test(ViewDriver::class, ['record' => $driver->id])->assertSeeHtml('data-form-reading="doubts"')->assertSee(__('driver.errors.national_id'))
        ->mountAction($action)->assertMountedActionModalSeeHtml('data-form-photo')
        ->assertSchemaStateSet(['country' => 'IRQ', 'rows.national_id' => '10000000001', 'rows.governorate' => Governorate::Basra])
        ->callMountedAction()->assertHasFormErrors(['rows.national_id', 'rows.registration_expires_on']);
    expect($driver->refresh()->full_name)->toBeNull();

    $page->fillForm(['body' => 'flatbed', 'rows' => ['national_id' => '100000000001', 'registration_expires_on' => '٢١/٩/'.(now()->year + 2)]])->callMountedAction()->assertHasNoErrors()
        ->assertSeeHtml('data-form-reading="confirmed"');
    $driver->refresh();
    expect($driver->full_name)->toBe('سائق تجريبي أول المثال')->and($driver->vehicle->body)->toBe(TruckBody::Flatbed)
        ->and($driver->vehicle->registration_expires_on->format('Y-m-d'))->toBe((now()->year + 2).'-09-21')
        ->and($driver->privateDetails->national_id)->toBe('100000000001')->and($driver->governorate)->toBe(Governorate::Basra)
        // "Changed by the driver" names only what the driver changed.
        ->and($driver->readings()->sole()->corrected)->toBe([])
        ->and(Activity::query()->where('event', 'form_confirmed')->exists())->toBeTrue();
});

it('keeps the form from staff without access to ID numbers', function () {
    fakePaperReader();
    $driver = driverWithForm();
    $this->actingAs(staff('sales'));
    Livewire::test(ViewDriver::class, ['record' => $driver->id])->assertDontSee(__('logistics.reading.check'));
});

it('says where a driver works', function (array $countries, ?string $where) {
    $driver = Driver::factory()->create();
    $driver->syncDestinations($countries);
    expect($driver->worksWhere())->toBe($where);
})->with([[[], null], [['IRQ'], 'inside'], [['JOR', 'SYR'], 'outside'], [['IRQ', 'JOR'], 'both']]);

it('shows which rows the driver changed, and keeps every row of the form', function () {
    $this->actingAs(logisticsAdmin());
    $driver = Driver::factory()->complete()->create();
    Livewire::test(ViewDriver::class, ['record' => $driver->id])->assertDontSee(__('logistics.fields.corrected'));

    $driver->readings()->create(['document' => DriverDocument::DriverForm, 'media_id' => 1, 'status' => ReadingStatus::Confirmed, 'corrected' => ['chassis_no', 'mother_name']]);
    Livewire::test(ViewDriver::class, ['record' => $driver->id])->assertSee(__('logistics.fields.corrected'))->assertSee(__('logistics.fields.mother_name'));

    Livewire::test(EditDriver::class, ['record' => $driver->id])
        ->fillForm(['private' => ['mother_name' => 'أم تجريبية أولى', 'residence_card_issuer' => 'مكتب المثال']])->call('save')->assertHasNoFormErrors();
    expect($driver->privateDetails()->sole()->mother_name)->toBe('أم تجريبية أولى');
});

it('does not keep a number to pay to for another way of being paid', function () {
    $this->actingAs(logisticsAdmin());
    $driver = Driver::factory()->complete(DriverStatus::Approved)->create(['pay_method' => PaymentMethod::Card]);
    $driver->privateDetails()->update(['pay_account' => encrypt('4000000000000123', false)]);
    $save = fn (array $data) => Livewire::test(EditDriver::class, ['record' => $driver->id])->assertDontSee('4000000000000123')->fillForm($data)->call('save')->assertHasNoFormErrors();
    $account = fn (): ?string => $driver->privateDetails()->sole()->pay_account;

    $save(['full_name' => 'سائق تجريبي آخر']);
    expect($account())->toBe('4000000000000123');
    $save(['pay_method' => 'bank', 'private' => ['pay_account' => 'TEST000001']]);
    expect($account())->toBe('TEST000001');
    $save(['pay_method' => 'cash']);
    expect($account())->toBeNull()->and($driver->refresh()->pay_method)->toBe(PaymentMethod::Cash)->and($driver->privateDetails()->sole()->national_id)->not->toBeNull();
});

it('does not send back a driver who is on a trip', function () {
    $this->actingAs(logisticsAdmin());
    $driver = borderTrip()->driver;

    Livewire::test(ViewDriver::class, ['record' => $driver->id])->callAction('reject', ['reason' => 'السنوية غير واضحة'])
        ->assertNotified(__('refusals.staff.busy'));
    expect($driver->refresh()->status)->toBe(DriverStatus::Approved)->and($driver->rejection_reason)->toBeNull();

    // Stopping them at once is another matter. Sent back afterwards, they can sign in to correct the file.
    Livewire::test(ViewDriver::class, ['record' => $driver->id])->callAction('suspend', ['reason' => 'سبب']);
    expect($driver->refresh()->status)->toBe(DriverStatus::Suspended);
    $driver->shipments()->update(['status' => ShipmentStatus::Cancelled]);
    app(ReviewDriver::class)->reject($driver, staff('admin'), 'سبب');
    expect($driver->refresh()->status)->toBe(DriverStatus::Rejected)->and($driver->user->suspended_at)->toBeNull();
});

it('approves, sends back with a reason, suspends and deletes', function () {
    $this->actingAs($admin = logisticsAdmin());
    $page = fn (Driver $driver) => Livewire::test(ViewDriver::class, ['record' => $driver->id]);

    $page(Driver::factory()->create())->assertActionDisabled('approve');

    $driver = Driver::factory()->complete()->create();
    $page($driver)->callAction('approve')->assertHasNoErrors();
    expect($driver->refresh()->status)->toBe(DriverStatus::Approved)->and($driver->is_available)->toBeTrue()->and($driver->reviewed_by)->toBe($admin->id);

    $page($driver)->callAction('reject', ['reason' => ''])->assertHasFormErrors(['reason']);
    $page($driver)->callAction('reject', ['reason' => 'صورة غير واضحة']);
    expect($driver->refresh()->status)->toBe(DriverStatus::Rejected)->and($driver->rejection_reason)->toBe('صورة غير واضحة')->and($driver->is_available)->toBeFalse();

    $page($driver)->callAction('suspend', ['reason' => 'سبب']);
    expect($driver->refresh()->user->suspended_at)->not->toBeNull();
    $page($driver)->callAction('approve');
    expect($driver->refresh()->user->suspended_at)->toBeNull();

    $page($driver)->callAction('delete');
    expect(Driver::find($driver->id))->toBeNull()->and(User::find($driver->user_id))->toBeNull()->and(Vehicle::find($driver->vehicle_id))->toBeNull();
});

it('logs each opening of ID numbers and document photos', function () {
    $driver = Driver::factory()->complete()->create();
    $driver->addMedia(UploadedFile::fake()->image('id.jpg'))->toMediaCollection(DriverDocument::Passport->value);
    $url = route('filament.admin.driver-document', [$driver, DriverDocument::Passport]);

    $this->get($url)->assertRedirect();
    $this->actingAs($driver->user)->get($url)->assertForbidden();
    $this->actingAs(staff('sales'))->get($url)->assertForbidden();
    // An admin without two-factor sign-in is sent to set it up first.
    $this->actingAs(staff('admin'))->get($url)->assertRedirect();

    $this->actingAs(logisticsAdmin())->get($url)->assertOk()->assertHeader('Content-Type', 'image/jpeg');
    $this->get(str_replace('passport', 'driving_licence', $url))->assertNotFound();
    Livewire::test(ViewDriver::class, ['record' => $driver->id])->assertDontSee($driver->privateDetails->national_id)
        ->mountAction('private')->assertMountedActionModalSee($driver->privateDetails->national_id);

    expect(Activity::query()->where('log_name', 'drivers')->whereIn('event', ['viewed_document', 'viewed_private'])->count())->toBe(2)
        ->and((string) Activity::query()->get()->toJson())->not->toContain($driver->privateDetails->national_id);
});

it('never shares a driver\'s photo through a public media link', function () {
    $driver = Driver::factory()->create();
    $media = $driver->addMedia(UploadedFile::fake()->image('id.jpg'))->toMediaCollection(DriverDocument::NationalIdFront->value);
    expect($media->disk)->toBe(Driver::DISK);
    $this->get(route('media.share', ShareLinks::encode($media->id)))->assertNotFound();
});

it('keeps companies and sites', function () {
    $this->actingAs(logisticsAdmin());
    Livewire::test(ManageOrganizations::class)
        ->callAction('create', ['name' => 'مصنع تجريبي', 'type' => OrganizationType::Manufacturer->value, 'status' => 'approved', 'country_iso3' => 'IRQ', 'contact_phone_e164' => '٠٧٧٠ ٠٠٠ ٠٠١١'])
        ->assertHasNoFormErrors();
    $factory = Organization::sole();
    expect($factory->contact_phone_e164)->toBe('+9647700000011');

    Livewire::test(ManageSites::class)
        ->callAction('create', ['name' => 'موقع التحميل', 'type' => 'manufacturer', 'organization_id' => $factory->id, 'country_iso3' => 'IRQ', 'latitude' => '33.3', 'longitude' => '44.4'])
        ->assertHasNoFormErrors();
    expect(Site::sole()->mapUrl())->toContain('33.3');
});

it('finds a product by its name in the forms of drivers and sites', function () {
    $this->actingAs(logisticsAdmin());
    $sulfur = Product::factory()->create(['name' => ['ar' => 'كبريت حبيبي', 'en' => 'Granular sulfur'], 'slug' => 'granular']);
    Product::factory()->create(['name' => ['ar' => 'بيتومين', 'en' => 'Bitumen']]);
    app()->setLocale('ar');

    $page = Livewire::test(EditDriver::class, ['record' => Driver::factory()->create()->id])->instance();
    $select = $page->getSchema('form')->getFlatFields()['products'];
    expect($select->getSearchResults('كبريت'))->toBe([$sulfur->id => 'كبريت حبيبي']);
});

it('finds drivers and companies by a phone number as people write it', function (string $typed) {
    $this->actingAs(logisticsAdmin());
    $driver = Driver::factory()->create();
    $driver->user->update(['phone_e164' => '+9647701234567']);
    $company = Organization::factory()->create(['contact_phone_e164' => '+9647701234567']);
    [$otherDriver, $otherCompany] = [Driver::factory()->create(), Organization::factory()->create(['contact_phone_e164' => '+9647809999999'])];

    Livewire::test(ListDrivers::class)->searchTable($typed)->assertCanSeeTableRecords([$driver])->assertCanNotSeeTableRecords([$otherDriver]);
    Livewire::test(ManageOrganizations::class)->searchTable($typed)->assertCanSeeTableRecords([$company])->assertCanNotSeeTableRecords([$otherCompany]);
})->with(['0770 123 4567', '٠٧٧٠١٢٣٤٥٦٧', '+964 770 123 4567']);

it('writes numbers in Arabic with the same digits as everywhere else', function () {
    $this->actingAs(logisticsAdmin());
    app()->setLocale('ar');
    $driver = Driver::factory()->complete()->create();
    $driver->vehicle->update(['tank_capacity_l' => 36000]);

    Livewire::test(ViewDriver::class, ['record' => $driver->id])->assertSee('36,000')->assertDontSee('٣٦');
});

it('still saves an order whose product and place were deleted since', function () {
    $this->actingAs(staff('owner'));
    $order = Order::factory()->create();
    $order->product->delete();
    $order->destination->delete();

    Livewire::test(EditOrder::class, ['record' => $order->id])->fillForm(['contract_reference' => 'SO-20270105-JOR-000012-C', 'loading_site_id' => Site::factory()->create()->id])->call('save')->assertHasNoFormErrors();

    expect($order->fresh()->contract_reference)->toBe('SO-20270105-JOR-000012-C');
});

it('shows a name written like a link as text in the bell of the office', function () {
    $admin = staff('admin');
    DriverSubmitted::dispatch(Driver::factory()->complete()->create(['full_name' => '<a href="https://evil.test">سائق</a>']));

    expect(str($admin->notifications()->sole()->data['title'])->sanitizeHtml()->toString())->toContain('سائق')->not->toContain('<a');
});

it('saves a Syrian driver with their own numbers and a flatbed', function () {
    $this->actingAs(logisticsAdmin());
    $driver = Driver::factory()->create();
    $edit = fn (array $data) => Livewire::test(EditDriver::class, ['record' => $driver->id])->fillForm($data)->call('save');
    $truck = ['plate_number' => '900001', 'plate_letter' => '', 'plate_region_code' => '81', 'ownership' => 'driver'];

    $edit(['private' => ['national_id' => '01020000001'], 'vehicle' => $truck])->assertHasFormErrors(['private.national_id', 'vehicle.plate_region_code']);
    $edit(['country_iso3' => 'SYR', 'private' => ['national_id' => '01020000001'], 'vehicle' => $truck])->assertHasNoFormErrors();
    expect($driver->refresh()->country_iso3)->toBe('SYR')->and($driver->vehicle)->plate_country_iso3->toBe('SYR')->body->toBe(TruckBody::Flatbed);
    $this->get(DriverResource::getUrl('view', ['record' => $driver]))->assertOk()->assertSee(TruckBody::Flatbed->getLabel());

    $edit(['country_iso3' => 'IRQ'])->assertHasFormErrors(['vehicle.plate_region_code']);
    $edit(['country_iso3' => 'IRQ', 'private' => ['national_id' => '100000000001'], 'vehicle' => [...$truck, 'plate_region_code' => '11', 'body' => 'tank']])->assertHasNoFormErrors();
    expect($driver->refresh()->vehicle)->plate_country_iso3->toBe('IRQ')->body->toBe(TruckBody::Tank);
});
