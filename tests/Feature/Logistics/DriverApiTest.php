<?php

use App\Enums\DriverStatus;
use App\Models\Driver;
use App\Models\Organization;
use App\Models\Product;
use App\Models\Vehicle;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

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

it('needs a signed-in driver', function () {
    $this->getJson('/api/v1/me')->assertUnauthorized();
    $this->putJson('/api/v1/me/driver/personal', personalDetails())->assertUnauthorized();
});
