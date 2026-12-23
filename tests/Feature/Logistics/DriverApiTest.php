<?php

use App\Drivers\DriverProfile;
use App\Enums\DriverStatus;
use App\Enums\TruckBody;
use App\Models\Driver;
use App\Models\Organization;
use App\Models\Product;
use App\Models\Vehicle;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Spatie\Activitylog\Models\Activity;

beforeEach(function () {
    openPhoneLogin();
    fakePaperReader();
    Storage::fake(Driver::DISK);
});

/** Invented details that pass every rule. */
function personalDetails(array $change = []): array
{
    return [
        'full_name' => 'سائق تجريبي أول', 'birth_date' => '1985-05-05', 'governorate' => 'baghdad', 'address' => 'عنوان تجريبي',
        'national_id' => '١٠٠٠ ٠٠٠٠ ٠٠٠١', 'licence_no' => 'TEST-1234', 'licence_expires_on' => now()->addYear()->format('Y-m-d'), ...$change,
    ];
}

function truckDetails(array $change = []): array
{
    return [
        'ownership' => 'driver', 'plate_number' => '90001', 'plate_letter' => 'x', 'plate_region_code' => '11', 'make' => 'Volvo',
        'registration_no' => 'REG-1', 'registration_expires_on' => now()->addYear()->format('Y-m-d'), 'is_heated' => '', ...$change,
    ];
}

it('takes a driver from the first step to waiting for approval', function () {
    demoCatalogue();
    $admin = staff('admin');
    $driver = Driver::factory()->create(['full_name' => null]);
    $this->actingAs($driver->user);

    $this->getJson('/api/v1/me')->assertJsonPath('data.missing.0', 'personal')->assertHeader('Cache-Control', 'no-store, private');
    $this->putJson('/api/v1/me/driver/personal', personalDetails())->assertOk()->assertJsonPath('data.masked.national_id', '••••0001');
    $this->putJson('/api/v1/me/driver/truck', truckDetails())->assertOk()->assertJsonPath('data.plate', '90001 · 11X');
    $this->putJson('/api/v1/me/driver/work', ['products' => [Product::first()->id], 'countries' => ['JOR', 'IRQ']])
        ->assertOk()->assertJsonPath('data.work.countries', ['IRQ', 'JOR']);

    // Every detail is typed, and still the paper form is needed. The other papers are not.
    $this->getJson('/api/v1/me')->assertJsonPath('data.missing', ['driver_form']);
    $this->postJson('/api/v1/me/driver/submit')->assertJsonValidationErrors('form');
    $photo = fn () => UploadedFile::fake()->image('id.jpg', 800, 500);
    $this->postJson('/api/v1/me/driver/documents/driver_form', ['file' => $photo()])->assertJsonValidationErrors('consent');
    expect($driver->refresh()->media()->count())->toBe(0);
    $this->postJson('/api/v1/me/driver/documents/driver_form', ['file' => $photo(), 'consent' => '1'])->assertOk()->assertJsonPath('data.documents.driver_form', true);
    $this->postJson('/api/v1/me/driver/submit')->assertOk()->assertJsonPath('data.status', 'submitted');

    expect($driver->refresh()->consent_at)->not->toBeNull()
        ->and($admin->notifications()->count())->toBe(1);

    // Sent: nothing about the person or the truck changes from the phone any more.
    $this->putJson('/api/v1/me/driver/personal', personalDetails())->assertConflict();
    $this->putJson('/api/v1/me/driver/truck', truckDetails())->assertConflict();
    // A missing paper can still be added, once; what we have seen is not replaced.
    $this->postJson('/api/v1/me/driver/documents/passport', ['file' => $photo()])->assertOk()->assertJsonPath('data.documents.passport', true);
    $this->postJson('/api/v1/me/driver/documents/passport', ['file' => $photo()])->assertConflict();
    $this->postJson('/api/v1/me/driver/documents/driver_form', ['file' => $photo(), 'consent' => '1'])->assertConflict();
    $this->putJson('/api/v1/me/driver/availability', ['available' => true])->assertConflict();
});

it('keeps ID numbers encrypted, sends them back masked and keeps them when left empty', function () {
    $driver = Driver::factory()->create();
    $this->actingAs($driver->user);
    $response = $this->putJson('/api/v1/me/driver/personal', personalDetails(['passport_no' => 'Z0000001']))->assertOk();

    expect($response->getContent())->not->toContain('100000000001')->not->toContain('Z0000001')->not->toContain('TEST-1234')
        ->and((string) json_encode(DB::table('driver_private_details')->first()))->not->toContain('100000000001')->not->toContain('Z0000001');

    $this->putJson('/api/v1/me/driver/personal', personalDetails(['national_id' => '', 'licence_no' => '', 'address' => '']))->assertOk();
    expect($driver->privateDetails()->sole()->national_id)->toBe('100000000001');
});

it('refuses wrong, expired or already registered details', function () {
    $first = Driver::factory()->create();
    $this->actingAs($first->user)->putJson('/api/v1/me/driver/personal', personalDetails())->assertOk();
    $this->putJson('/api/v1/me/driver/truck', truckDetails())->assertOk();

    $this->actingAs(Driver::factory()->create()->user);
    $this->putJson('/api/v1/me/driver/personal', personalDetails())->assertJsonValidationErrors(['national_id' => __('driver.errors.taken')]);
    $this->putJson('/api/v1/me/driver/truck', truckDetails())->assertJsonValidationErrors('plate_number');
    $this->putJson('/api/v1/me/driver/personal', personalDetails([
        'national_id' => '12345', 'birth_date' => now()->subYears(10)->format('Y-m-d'), 'licence_expires_on' => '2020-01-01', 'governorate' => 'paris',
    ]))->assertJsonValidationErrors(['national_id', 'birth_date', 'licence_expires_on', 'governorate']);
    $this->putJson('/api/v1/me/driver/truck', truckDetails(['plate_region_code' => '40', 'ownership' => 'company']))
        ->assertJsonValidationErrors(['plate_region_code', 'organization_id']);
    $this->putJson('/api/v1/me/driver/work', ['countries' => ['USA']])->assertJsonValidationErrors('countries.0');
    $this->postJson('/api/v1/me/driver/documents/passport', ['file' => UploadedFile::fake()->create('id.pdf', 10, 'application/pdf')])->assertJsonValidationErrors('file');
    $this->postJson('/api/v1/me/driver/documents/selfie', ['file' => UploadedFile::fake()->image('id.jpg')])->assertNotFound();
});

it('offers approved cargo companies only', function () {
    $carrier = Organization::factory()->carrier()->create();
    $pending = Organization::factory()->carrier()->create(['status' => 'pending']);
    $driver = Driver::factory()->create();
    $this->actingAs($driver->user);

    $this->getJson('/api/v1/driver/options')->assertOk()->assertJsonPath('carriers', [['id' => $carrier->id, 'name' => $carrier->name]]);
    $this->putJson('/api/v1/me/driver/truck', truckDetails(['ownership' => 'company', 'organization_id' => $pending->id]))->assertJsonValidationErrors('organization_id');
    $this->putJson('/api/v1/me/driver/truck', truckDetails(['ownership' => 'company', 'organization_id' => $carrier->id]))->assertOk()->assertJsonPath('data.company', $carrier->name);
});

it('never rewrites a truck two drivers share', function () {
    $vehicle = Vehicle::factory()->create();
    [$one] = Driver::factory()->count(2)->create(['vehicle_id' => $vehicle->id]);
    $this->actingAs($one->user)->putJson('/api/v1/me/driver/truck', truckDetails())->assertOk();

    expect($vehicle->refresh()->plate_number)->not->toBe('90001')->and($one->refresh()->vehicle_id)->not->toBe($vehicle->id);
});

it('lets an approved driver change availability and work only', function () {
    demoCatalogue();
    $driver = Driver::factory()->complete(DriverStatus::Approved)->create();
    $this->actingAs($driver->user);

    $this->putJson('/api/v1/me/driver/availability', ['available' => true])->assertOk()->assertJsonPath('data.available', true);
    $this->putJson('/api/v1/me/driver/work', ['products' => [Product::first()->id], 'countries' => ['TUR']])->assertOk();
    $this->putJson('/api/v1/me/driver/personal', personalDetails())->assertConflict();
});

it('takes the date of the insurance, and the permission of an owner only for a truck that is someone else\'s', function () {
    $driver = Driver::factory()->create();
    $this->actingAs($driver->user);
    $photo = fn () => UploadedFile::fake()->image('paper.jpg', 800, 500);
    $ends = now()->addMonths(4)->format('Y-m-d');

    $this->putJson('/api/v1/me/driver/truck', truckDetails(['insurance_expires_on' => now()->subDay()->format('Y-m-d')]))->assertJsonValidationErrors('insurance_expires_on');
    $mine = $this->putJson('/api/v1/me/driver/truck', truckDetails(['insurance_expires_on' => $ends]))->assertOk()->assertJsonPath('data.truck.insurance_expires_on', $ends);
    expect($mine->json('data.can_add'))->toContain('truck_insurance')->not->toContain('owner_permission')->and($driver->refresh()->nextExpiry()[0])->toBe('insurance');
    $this->postJson('/api/v1/me/driver/documents/owner_permission', ['file' => $photo()])->assertConflict();
    expect(DriverProfile::missing($driver))->not->toContain('owner_permission');

    $theirs = $this->putJson('/api/v1/me/driver/truck', truckDetails(['ownership' => 'other', 'owner_name' => 'مالك تجريبي']))->assertOk();
    expect($theirs->json('data.can_add'))->toContain('owner_permission')->and($theirs->json('data.missing'))->not->toContain('owner_permission')
        ->and(DriverProfile::missing($driver->refresh()))->toContain('owner_permission');
    $this->postJson('/api/v1/me/driver/documents/owner_permission', ['file' => $photo()])->assertOk()->assertJsonPath('data.documents.owner_permission', true);
    $this->postJson('/api/v1/me/driver/documents/truck_insurance', ['file' => $photo()])->assertOk()->assertJsonPath('data.documents.truck_insurance', true);
    expect(DriverProfile::missing($driver->refresh()))->not->toContain('owner_permission');
});

it('keeps how the driver wants to be paid, with the number encrypted and masked', function () {
    $driver = Driver::factory()->complete(DriverStatus::Approved)->create();
    $this->actingAs($driver->user)->getJson('/api/v1/me')->assertJsonPath('data.pay', ['method' => null, 'label' => null, 'account' => null]);
    $pay = fn (array $data) => $this->putJson('/api/v1/me/driver/pay', $data, ['Accept-Language' => 'ar']);

    // Arabic digits and spaces, as phones write them.
    $saved = $pay(['method' => 'card', 'account' => '٤٠٠٠ ٠٠٠٠ ٠٠٠٠ ٠١٢٣'])->assertOk()->assertJsonPath('data.pay', ['method' => 'card', 'label' => 'بطاقة', 'account' => '••••0123']);
    expect($saved->getContent())->not->toContain('4000000000000123')
        ->and((string) json_encode(DB::table('driver_private_details')->first()))->not->toContain('0123')
        ->and($driver->refresh()->privateDetails->pay_account)->toBe('4000000000000123')->and($driver->pay_changed_at)->not->toBeNull()
        ->and(json_encode(Activity::query()->where('event', 'pay_changed')->sole()))->not->toContain('4000000000000123')->toContain('card');

    // The same way and an empty field: nothing changes, and it is not a change to call about.
    $driver->forceFill(['pay_changed_at' => '2026-01-01'])->save();
    $pay(['method' => 'card', 'account' => ''])->assertOk()->assertJsonPath('data.pay.account', '••••0123');
    expect($driver->refresh()->pay_changed_at->format('Y'))->toBe('2026')->and($driver->pay_changed_at->isSameDay('2026-01-01'))->toBeTrue();

    // Another way needs its own number, and cash needs none and forgets the old one.
    $pay(['method' => 'bank', 'account' => ''])->assertJsonValidationErrors('account');
    $pay(['method' => 'bank', 'account' => 'iq00 test 0000 0000 0000 001'])->assertOk()->assertJsonPath('data.pay.account', '••••0001');
    // A name is of no use without its beginning, and the driver has just written it.
    $pay(['method' => 'transfer', 'account' => 'مستلم تجريبي، مكتب الاختبار'])->assertOk()->assertJsonPath('data.pay.account', 'مستلم تجريبي، مكتب الاختبار');
    expect($driver->refresh()->privateDetails->pay_account)->toBe('مستلم تجريبي، مكتب الاختبار');
    $pay(['method' => 'cash'])->assertOk()->assertJsonPath('data.pay', ['method' => 'cash', 'label' => 'نقداً', 'account' => null]);
    expect($driver->refresh()->privateDetails->pay_account)->toBeNull()->and($driver->privateDetails->national_id)->not->toBeNull();
});

it('refuses a wrong number to pay to', function (array $data, string $field) {
    $driver = Driver::factory()->complete(DriverStatus::Approved)->create();
    $this->actingAs($driver->user)->putJson('/api/v1/me/driver/pay', $data, ['Accept-Language' => 'ar'])->assertJsonValidationErrors($field === 'method' ? $field : ['account' => __("driver.errors.{$field}", locale: 'ar')]);
    expect($driver->refresh()->pay_method)->toBeNull();
})->with([
    'no way' => [[], 'method'], 'unknown way' => [['method' => 'gold', 'account' => '1234567'], 'method'], 'a list as the way' => [['method' => ['card']], 'method'],
    'a short card' => [['method' => 'card', 'account' => '4000 0000 0000'], 'card'], 'letters on a card' => [['method' => 'card', 'account' => '4000 0000 0000 00AB'], 'card'],
    'a short account' => [['method' => 'bank', 'account' => '123'], 'bank'], 'nobody to collect' => [['method' => 'transfer', 'account' => 'علي'], 'collector'],
]);

it('asks nobody how to be paid when their company is paid, or when they are suspended', function () {
    $driver = Driver::factory()->complete(DriverStatus::Approved)->create(['organization_id' => Organization::factory()->carrier()]);
    $this->actingAs($driver->user)->getJson('/api/v1/me')->assertJsonPath('data.pay', null);
    $this->putJson('/api/v1/me/driver/pay', ['method' => 'cash'])->assertConflict();
    $gone = Driver::factory()->complete(DriverStatus::Suspended)->create();
    $this->actingAs($gone->user)->putJson('/api/v1/me/driver/pay', ['method' => 'cash'])->assertConflict();
});

it('needs a signed-in driver', function () {
    $this->getJson('/api/v1/me')->assertUnauthorized();
    $this->putJson('/api/v1/me/driver/pay', ['method' => 'cash'])->assertUnauthorized();
    $this->putJson('/api/v1/me/driver/personal', personalDetails())->assertUnauthorized();
});

it('registers a driver and a flatbed from Syria by their own numbers', function () {
    $driver = Driver::factory()->create(['full_name' => null]);
    $this->actingAs($driver->user);
    $this->getJson('/api/v1/me')->assertJsonPath('data.country', 'IRQ');
    $this->putJson('/api/v1/me/driver/country', ['country' => 'JOR'])->assertJsonValidationErrors('country');
    $this->putJson('/api/v1/me/driver/country', ['country' => 'SYR'])->assertOk()->assertJsonPath('data.country', 'SYR');

    $this->putJson('/api/v1/me/driver/personal', personalDetails(['governorate' => 'baghdad', 'national_id' => '12']))->assertJsonValidationErrors(['national_id' => __('driver.errors.check')]);
    $this->putJson('/api/v1/me/driver/personal', personalDetails(['governorate' => 'دمشق', 'national_id' => '010 2000 0001']))->assertOk();
    $truck = Arr::except(truckDetails(['plate_number' => '٩٠٠٠٠١_٨١']), ['plate_letter', 'plate_region_code']);
    $this->putJson('/api/v1/me/driver/truck', $truck)->assertOk()->assertJsonPath('data.plate', '900001 · 81')->assertJsonPath('data.work.body', null);
    // Syrian tank trucks do not load here, whatever the phone says.
    $this->putJson('/api/v1/me/driver/work', ['countries' => ['IRQ'], 'body' => 'tank'])->assertOk()->assertJsonPath('data.missing', ['driver_form']);
    expect($driver->refresh()->governorate)->toBeNull()->and($driver->vehicle)->body->toBe(TruckBody::Flatbed)->plate_country_iso3->toBe('SYR');

    // Changed to Iraqi by mistake or on purpose: the numbers must be Iraqi before the file is sent.
    $this->putJson('/api/v1/me/driver/country', ['country' => 'IRQ'])->assertOk()->assertJsonPath('data.missing', ['personal', 'truck', 'driver_form']);
    $this->putJson('/api/v1/me/driver/truck', $truck)->assertJsonValidationErrors(['plate_number', 'plate_letter', 'plate_region_code']);

    $driver->update(['status' => DriverStatus::Submitted]);
    $this->putJson('/api/v1/me/driver/country', ['country' => 'SYR'])->assertConflict();
});

it('lets an Iraqi driver say that the truck is a flatbed, until the file is sent', function () {
    $driver = Driver::factory()->complete(DriverStatus::Draft)->create();
    $this->actingAs($driver->user);
    $work = fn (string $body) => $this->putJson('/api/v1/me/driver/work', ['countries' => ['IRQ'], 'body' => $body]);

    $this->getJson('/api/v1/me')->assertJsonPath('data.work.body', 'tank');
    $work('boat')->assertJsonValidationErrors('body');
    $work('flatbed')->assertOk()->assertJsonPath('data.work.body', 'flatbed');
    $driver->update(['status' => DriverStatus::Approved]);
    $work('tank')->assertOk()->assertJsonPath('data.work.body', 'flatbed');
});
