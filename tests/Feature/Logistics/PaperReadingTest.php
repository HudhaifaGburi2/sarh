<?php

use App\Drivers\Reading\DriverPapers;
use App\Drivers\Reading\PaperNotRead;
use App\Drivers\Reading\PaperReader;
use App\Drivers\Reading\PythonPaperReader;
use App\Enums\DriverDocument;
use App\Enums\DriverStatus;
use App\Enums\Governorate;
use App\Enums\ReadingStatus;
use App\Enums\TruckBody;
use App\Jobs\ReadDriverPaper;
use App\Models\Driver;
use App\Models\Organization;
use App\Models\Vehicle;
use App\Support\PersonName;
use Illuminate\Http\UploadedFile;
use Illuminate\Process\PendingProcess;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Spatie\ResponseCache\Facades\ResponseCache;

beforeEach(function () {
    openPhoneLogin();
    Storage::fake(Driver::DISK);
    $this->reader = fakePaperReader();
    $this->driver = Driver::factory()->create(['full_name' => null]);
    $this->actingAs($this->driver->user);
});

function photograph(DriverDocument $paper = DriverDocument::DriverForm): TestResponse
{
    return test()->postJson("/api/v1/me/driver/documents/{$paper->value}", ['file' => UploadedFile::fake()->image('paper.jpg', 900, 1200), 'consent' => '1']);
}

function confirmForm(array $values = []): TestResponse
{
    return test()->putJson('/api/v1/me/driver/readings/driver_form', ['values' => $values]);
}

/** @return array<string, string> the rows the driver is asked about: name => why */
function questions(TestResponse $response, string $paper = 'driver_form'): array
{
    return collect($response->json("data.readings.{$paper}.fields"))->whereNotNull('problem')->pluck('problem', 'name')->all();
}

it('fills the whole file from one photo of the form', function () {
    $response = photograph()->assertOk()->assertJsonPath('data.readings.driver_form.status', 'check');
    expect(questions($response))->toBe([])
        ->and($response->json('data.readings.driver_form.fields'))->toHaveCount(26)
        // Every row passed: the file is filled before the driver has looked.
        ->and($this->driver->refresh()->full_name)->toBe('سائق تجريبي أول المثال')->and($this->driver->vehicle->plate())->toBe('90001 · 11X')
        ->and($this->driver->privateDetails->national_id)->toBe('100000000001');

    confirmForm()->assertOk()->assertJsonPath('data.readings.driver_form.status', 'confirmed')
        ->assertJsonPath('data.readings.driver_form.fields', [])
        ->assertJsonPath('data.missing', ['work'])
        ->assertJsonPath('data.masked.national_id', '••••0001');

    $driver = $this->driver->refresh();
    $private = $driver->privateDetails;
    expect($driver->full_name)->toBe('سائق تجريبي أول المثال')->and($driver->user->name)->toBe($driver->full_name)
        // The wider place comes first: a street named after Baghdad does not move him there.
        ->and($driver->governorate)->toBe(Governorate::Basra)
        ->and($driver->reading_consent_at)->not->toBeNull()
        ->and($driver->vehicle->plate())->toBe('90001 · 11X')
        ->and($driver->vehicle->chassis_no)->toBe('TEST0000000000001')
        // Someone else's truck is normal, not a mistake.
        ->and($driver->vehicle->ownership->value)->toBe('other')->and($driver->vehicle->owner_name)->toBe('مالك تجريبي ثان')
        ->and($private->mother_name)->toBe('أم تجريبية أولى')->and($private->wife_name)->toBe('زوجة تجريبية أولى')
        ->and($private->ration_card_no)->toBe('000001')->and($private->form_phone)->toBe('07700000009')
        ->and($driver->readings()->sole()->values)->toBeNull();
});

it('asks only about the row that is wrong', function () {
    $this->reader->change = ['national_id' => '10000000001'];
    $this->reader->problems = ['national_id' => 'check'];

    expect(questions(photograph()))->toBe(['national_id' => __('driver.errors.national_id')]);
    confirmForm(['national_id' => '1000000000'])->assertJsonValidationErrors(['national_id' => __('driver.errors.national_id')]);
    expect($this->driver->refresh()->vehicle_id)->toBeNull();

    confirmForm(['national_id' => '١٠٠٠ ٠٠٠٠ ٠٠٠١'])->assertOk()->assertJsonPath('data.missing', ['work']);
    expect($this->driver->refresh()->privateDetails->national_id)->toBe('100000000001')
        ->and($this->driver->readings()->sole()->corrected)->toBe(['national_id']);
});

it('explains each kind of doubt', function () {
    $this->reader->change = ['governorate' => '', 'address' => '', 'registration_expires_on' => '2020-01-01', 'chassis_no' => 'TEST001', 'birth_date' => '1985'];
    $this->reader->problems = ['governorate' => 'missing', 'address' => 'missing', 'chassis_no' => 'check', 'birth_date' => 'check', 'wife_name' => 'unreadable'];

    expect(questions(photograph()))->toEqualCanonicalizing([
        'governorate' => __('driver.errors.required'), 'address' => __('driver.errors.required'), 'registration_expires_on' => __('driver.errors.expired'),
        'chassis_no' => __('driver.errors.check'), 'birth_date' => __('driver.errors.check'), 'wife_name' => __('driver.errors.unreadable'),
    ]);

    // An older truck's short chassis number is right when the driver says so.
    confirmForm(['governorate' => 'basra', 'address' => 'البصرة', 'registration_expires_on' => now()->addYear()->format('Y-m-d'), 'chassis_no' => 'TEST001', 'birth_date' => '1985-05-05', 'wife_name' => ''])->assertOk();
    expect($this->driver->refresh()->vehicle->chassis_no)->toBe('TEST001')
        ->and($this->driver->readings()->sole()->corrected)->not->toContain('chassis_no');
});

it('names the number that another driver already has', function () {
    photograph();
    confirmForm()->assertOk();
    $this->actingAs(Driver::factory()->create()->user);

    expect(questions(photograph()))->toHaveKeys(['national_id', 'chassis_no'])->not->toHaveKey('mother_name');
    confirmForm(['national_id' => '100000000002', 'chassis_no' => 'TEST0000000000002'])->assertJsonValidationErrors(['plate_number' => __('driver.errors.taken')]);
});

it('sees whose truck it is from the owner row', function (string $owner, string $ownership) {
    Organization::factory()->carrier()->create(['name' => 'شركة المثال للنقل']);
    $this->reader->change = ['owner_name' => $owner];
    photograph();
    confirmForm()->assertOk();
    expect($this->driver->refresh()->vehicle->ownership->value)->toBe($ownership)->and($this->driver->organization_id !== null)->toBe($ownership === 'company');
})->with([['', 'driver'], ['سائق تجريبى اول', 'driver'], ['سائق آخر تماماً', 'other'], ['شركة المثال للنقل', 'company']]);

it('keeps the photo and lets the driver type when it cannot be read', function (Closure $break, bool $wrongPaper, bool $byHand) {
    $break($this->reader);
    photograph()->assertOk()->assertJsonPath('data.documents.driver_form', true)
        ->assertJsonPath('data.readings.driver_form.status', 'failed')->assertJsonPath('data.readings.driver_form.wrong_paper', $wrongPaper)
        ->assertJsonPath('data.readings.driver_form.by_hand', $byHand);
    confirmForm()->assertConflict();
    $this->putJson('/api/v1/me/driver/personal', ['full_name' => 'سائق تجريبي أول', 'birth_date' => '1985-05-05', 'governorate' => 'basra', 'address' => 'البصرة', 'national_id' => '100000000001'])->assertOk();

    // A better photo starts again.
    [$this->reader->ready, $this->reader->failure, $this->reader->found] = [true, null, true];
    photograph()->assertJsonPath('data.readings.driver_form.status', 'check');
})->with([
    'not a form' => [fn ($reader) => $reader->found = false, true, false],
    'no answer' => [fn ($reader) => $reader->failure = new PaperNotRead('no usable answer'), false, false],
    'no key' => [fn ($reader) => $reader->ready = false, false, true],
]);

it('stops asking the provider after ten photos a day', function () {
    config(['sarh.reading.per_day_driver' => 2]);
    photograph();
    photograph()->assertJsonPath('data.readings.driver_form.status', 'check');
    photograph()->assertOk()->assertJsonPath('data.readings.driver_form.status', 'failed');
    expect($this->reader->asked)->toHaveCount(2);
});

it('reads the licence without a word, before or after sending', function (DriverStatus $status) {
    $driver = Driver::factory()->complete($status)->create(['licence_expires_on' => null, 'reading_consent_at' => now()]);
    $driver->privateDetails->update(['licence_no' => null]);
    $this->actingAs($driver->user);

    photograph(DriverDocument::DrivingLicence)->assertOk()->assertJsonPath('data.documents.driving_licence', true);
    expect($driver->refresh()->privateDetails->licence_no)->toBe('TEST1234')->and($driver->licence_expires_on)->not->toBeNull()
        ->and($driver->status)->toBe($status);

    if ($status === DriverStatus::Submitted) {
        $this->putJson('/api/v1/me/driver/readings/driving_licence', ['values' => ['licence_no' => 'OTHER']])->assertConflict();
    }
})->with([DriverStatus::Draft, DriverStatus::Submitted]);

it('asks for the licence rows it could not read', function () {
    $this->reader->failure = new PaperNotRead('test');
    $this->driver->update(['reading_consent_at' => now()]);

    expect(questions(photograph(DriverDocument::DrivingLicence), 'driving_licence'))->toHaveKeys(['licence_no', 'licence_expires_on']);
    $this->putJson('/api/v1/me/driver/readings/driving_licence', ['values' => ['licence_no' => 'T-1', 'licence_expires_on' => now()->addYear()->format('Y-m-d')]])->assertOk();
    expect($this->driver->refresh()->privateDetails->licence_no)->toBe('T1');
});

it('sends no licence to the provider before the driver agreed', function () {
    photograph(DriverDocument::DrivingLicence)->assertOk()->assertJsonPath('data.readings', []);
    expect($this->reader->asked)->toBe([]);
});

it('keeps what it read encrypted, and shows it to its driver only until confirmed', function () {
    photograph();
    $row = (string) json_encode(DB::table('driver_readings')->first(), JSON_UNESCAPED_UNICODE);
    expect($row)->not->toContain('100000000001')->not->toContain('تجريبي');
    $this->actingAs(Driver::factory()->create()->user)->getJson('/api/v1/me')->assertJsonPath('data.readings', []);

    $this->actingAs($this->driver->user);
    confirmForm();
    $shown = (string) $this->getJson('/api/v1/me')->getContent();
    expect($shown)->not->toContain('100000000001')->not->toContain('07700000009')
        ->and((string) json_encode(DB::table('driver_private_details')->first(), JSON_UNESCAPED_UNICODE))->not->toContain('تجريبية');
});

it('waits on its own queue, drops an older photo and gives up when the worker is gone', function () {
    Queue::fake();
    photograph()->assertJsonPath('data.readings.driver_form.status', 'queued');
    Queue::assertPushedOn('papers', ReadDriverPaper::class);
    $old = $this->driver->readings()->sole();
    $old->media_id = 0;
    (new ReadDriverPaper($old))->handle($this->reader, app(DriverPapers::class));
    expect($this->reader->asked)->toBe([])->and($old->status)->toBe(ReadingStatus::Queued);

    $this->travel(6)->minutes();
    $this->getJson('/api/v1/me')->assertJsonPath('data.readings.driver_form.status', 'failed');
});

it('runs the Python reader with the key in its environment only', function (string $provider, string $variable) {
    config(['sarh.reading.key' => 'test-key', 'sarh.reading.provider' => $provider]);
    Process::fake(['*' => Process::result(json_encode(['ok' => true, 'found' => true, 'values' => ['full_name' => 'س'], 'problems' => [], 'model' => 'm', 'input_tokens' => 1, 'output_tokens' => 2]))]);
    $reader = new PythonPaperReader;

    expect($reader->isReady())->toBeTrue()->and($reader->read(DriverDocument::DriverForm, '/tmp/x.jpg', 'image/jpeg')->values)->toBe(['full_name' => 'س']);
    Process::assertRan(fn (PendingProcess $process): bool => $process->environment[$variable] === 'test-key'
        && ! str_contains((string) json_encode($process->command), 'test-key') && ! str_contains((string) $process->input, 'test-key')
        && json_decode((string) $process->input, true)['paper'] === 'driver_form');
})->with([['openrouter', 'OPENROUTER_API_KEY'], ['claude', 'ANTHROPIC_API_KEY']]);

it('fills nothing while one row is in doubt, and never replaces what the file has', function () {
    $this->reader->problems = ['make' => 'unreadable'];
    photograph();
    expect($this->driver->refresh()->full_name)->toBeNull()->and($this->driver->vehicle_id)->toBeNull();
    confirmForm()->assertOk();

    // Another photo of a complete file waits for a yes.
    [$this->reader->problems, $this->reader->change] = [[], ['full_name' => 'اسم آخر من صورة ثانية']];
    photograph()->assertJsonPath('data.readings.driver_form.status', 'check');
    expect($this->driver->refresh()->full_name)->toBe('سائق تجريبي أول المثال');
    confirmForm()->assertOk();
    expect($this->driver->refresh()->full_name)->toBe('اسم آخر من صورة ثانية');
});

it('knows an OpenRouter key whatever provider is set', function () {
    $config = function (array $env): array {
        foreach (['SARH_READING_API_KEY', 'SARH_READING_PROVIDER', 'SARH_READING_MODEL'] as $name) {
            $_SERVER[$name] = $_ENV[$name] = $env[$name] ?? '';
        }
        $reading = (require config_path('sarh.php'))['reading'];
        foreach (['SARH_READING_API_KEY', 'SARH_READING_PROVIDER', 'SARH_READING_MODEL'] as $name) {
            unset($_SERVER[$name], $_ENV[$name]);
        }

        return [$reading['provider'], $reading['model']];
    };
    expect($config([]))->toBe(['openrouter', 'google/gemini-3.8-flash'])
        ->and($config(['SARH_READING_API_KEY' => 'sk-or-test', 'SARH_READING_PROVIDER' => 'claude']))->toBe(['openrouter', 'google/gemini-3.8-flash'])
        ->and($config(['SARH_READING_API_KEY' => 'test', 'SARH_READING_PROVIDER' => 'claude'])[0])->toBe('claude');
});

it('never repeats what Python printed', function () {
    Process::fake(['*' => Process::result('', 'Traceback: 100000000001', 1)]);
    expect(fn () => (new PythonPaperReader)->read(DriverDocument::DriverForm, '/tmp/x.jpg', 'image/jpeg'))->toThrow(PaperNotRead::class, 'reader failed with exit code 1');

    app()->forgetInstance(PaperReader::class);
    config(['sarh.reading.key' => '']);
    expect((new PythonPaperReader)->isReady())->toBeFalse();
});

it('has the same papers in PHP and in Python', function () {
    $python = (string) file_get_contents(base_path('reader/sarh_reader/papers.py'));
    foreach (DriverDocument::cases() as $document) {
        expect(str_contains($python, "\"{$document->value}\":"))->toBe($document->isRead());
    }
});

it('finds a governorate in a line of text', function (string $text, ?Governorate $expected) {
    expect(Governorate::fromText($text))->toBe($expected);
})->with([['بغداد / المثال ديالى', Governorate::Baghdad], ['محافظة ذي قار', Governorate::DhiQar], ['الموصل', Governorate::Nineveh], ['Basra', Governorate::Basra], ['صلاح الدين', Governorate::Saladin], ['', null], ['مكان آخر', null]]);

it('compares names as people write them', function () {
    expect(PersonName::same('أحمد علي', 'احمد على'))->toBeTrue()
        ->and(PersonName::same('أحمد علي حسن', 'احمد علي حسن المثال'))->toBeTrue()
        ->and(PersonName::same('أحمد علي', 'احمد علي حسن المثال'))->toBeFalse()
        ->and(PersonName::same('', 'احمد'))->toBeFalse();
});

it('asks for a new code once a month', function () {
    $this->driver->user->forceFill(['last_login_at' => now()])->save();
    $this->travel(29)->days();
    $this->getJson('/api/v1/me')->assertOk();
    $this->travel(2)->days();
    $this->getJson('/api/v1/me')->assertUnauthorized();
    $this->assertGuest();
    expect($this->driver->refresh()->exists)->toBeTrue();
});

it('leaves the public pages in the cache when a driver sends a photo', function () {
    ResponseCache::spy();
    photograph()->assertOk();
    ResponseCache::shouldNotHaveReceived('clear');
});

it('leaves a truck shared with another driver alone', function () {
    $vehicle = Vehicle::factory()->create();
    Driver::factory()->create(['vehicle_id' => $vehicle->id]);
    $this->driver->update(['vehicle_id' => $vehicle->id]);
    photograph();
    confirmForm()->assertOk();
    expect($this->driver->refresh()->vehicle_id)->not->toBe($vehicle->id);
});

it('asks a Syrian driver nothing about Iraqi numbers', function () {
    $this->putJson('/api/v1/me/driver/country', ['country' => 'SYR'])->assertOk();
    $this->reader->change = ['governorate' => 'دمشق', 'national_id' => '01020000001', 'plate_number' => '900001_81', 'plate_letter' => '', 'plate_region_code' => ''];
    $this->reader->problems = ['national_id' => 'check', 'governorate' => 'missing', 'plate_number' => 'check', 'plate_letter' => 'missing', 'plate_region_code' => 'missing'];
    $fields = photograph()->assertOk()->json('data.readings.driver_form.fields');
    expect(collect($fields)->whereNotNull('problem')->all())->toBe([]);

    confirmForm()->assertOk()->assertJsonPath('data.missing', ['work'])->assertJsonPath('data.plate', '900001 · 81');
    expect($this->driver->refresh()->vehicle->body)->toBe(TruckBody::Flatbed)->and($this->driver->privateDetails->national_id)->toBe('01020000001');
});
