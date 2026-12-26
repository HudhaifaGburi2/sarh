<?php

use App\Drivers\Reading\DriverPapers;
use App\Drivers\Reading\PaperNotRead;
use App\Drivers\ReviewDriver;
use App\Enums\DriverDocument;
use App\Enums\DriverStatus;
use App\Enums\ProductFamily;
use App\Enums\ReadingStatus;
use App\Enums\TruckBody;
use App\Events\DriverReviewed;
use App\Models\Driver;
use App\Models\User;
use App\Models\WhatsAppConversation;
use App\Models\WhatsAppMessage;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    $this->reader = openWhatsAppBot();
});

function theDriver(): Driver
{
    return Driver::query()->sole();
}

/** Theirs, where the test has made another. */
function chatDriver(): Driver
{
    return Driver::query()->whereRelation('user', 'phone_e164', '+9647700000001')->sole();
}

/** From the first word to a file that waits for staff. */
function registers(): void
{
    sendsPhoto();
    taps('reg.right');
    taps('reg.go:both');
    botSaid();
}

it('registers a driver with one photo and three taps', function () {
    demoCatalogue();
    writes('هلا');
    expect($welcome = botAnswer())->text->toBe(welcomeText())->buttons->toBe(['buy.quote', 'buy.driver', 'human'])
        ->and($welcome['raw']['interactive']['header']['image']['link'])->toEndWith('/bot/logo.png');
    taps('buy.driver');
    expect($form = botAnswer())->text->toBe(__('bot.form'))->buttons->toBe(['reg.blank', 'human', 'home'])
        ->and($form['raw']['interactive']['header']['image']['link'])->toEndWith('/bot/form-example.png')
        ->and(User::query()->count())->toBe(0);

    sendsPhoto();
    $check = botAnswer();
    expect($check['text'])->toStartWith(__('bot.check'))->toContain('سائق تجريبي أول المثال')->toContain('05/05/1985')->toContain('100000000001')
        ->and(mb_strlen($check['text']))->toBeLessThanOrEqual(1024)
        ->and($check['buttons'])->toBe(['reg.right', 'reg.wrong']);
    // Every row passed, so the details are in the file already; the driver still says whether they are right.
    expect(theDriver())->full_name->toBe('سائق تجريبي أول المثال')->status->toBe(DriverStatus::Draft)->consent_version->toBe(DriverPapers::CONSENT_VERSION)
        ->and(theDriver()->user->phone_e164)->toBe('+9647700000001');

    taps('reg.right');
    expect(botAnswer())->text->toBe(__('bot.body'))->buttons->toBe(['reg.body:tank', 'reg.body:flatbed']);
    taps('reg.body:flatbed');
    expect($carries = botAnswer())->text->toBe(__('bot.carries'))->and($carries['buttons'])->toBe(['reg.carry:all', 'reg.carry:bitumen', 'reg.carry:sulfur', 'reg.back']);
    taps('reg.carry:bitumen');
    expect(botAnswer())->text->toBe(__('bot.goes'))->buttons->toBe(['reg.go:in', 'reg.go:out', 'reg.go:both', 'reg.back']);
    taps('reg.go:in');
    expect(botAnswer())->text->toStartWith(__('bot.submitted'));

    $driver = theDriver();
    expect($driver)->status->toBe(DriverStatus::Submitted)->full_name->toBe('سائق تجريبي أول المثال')
        ->and($driver->privateDetails->national_id)->toBe('100000000001')
        ->and($driver->destinations())->toBe(['IRQ'])
        ->and($driver->carries->all())->toBe([ProductFamily::Bitumen])
        ->and($driver->products->modelKeys())->toEqualCanonicalizing(ProductFamily::Bitumen->products()->pluck('id')->all())->not->toBeEmpty()
        ->and($driver->vehicle->body)->toBe(TruckBody::Flatbed)
        ->and($driver->document(DriverDocument::DriverForm))->not->toBeNull()
        ->and($driver->user->hasAnyRole(['owner', 'sales']))->toBeFalse();

    writes('شنو صار؟');
    expect(botAnswer())->text->toBe(__('bot.submitted_wait'));
});

it('asks only for the row that is wrong, until it is right', function () {
    $this->reader->change = ['national_id' => '10000000001'];
    $this->reader->problems = ['national_id' => 'check'];
    sendsPhoto();
    expect(botAnswer())->text->toContain(__('bot.rows.national_id'), __('driver.errors.national_id'), '10000000001')->buttons->toBe(['human']);

    writes('123');
    expect(botAnswer())->text->toContain(__('driver.errors.national_id'));
    writes('١٠٠٠ ٠٠٠٠ ٠٠٠١');
    expect(botAnswer())->text->toStartWith(__('bot.check'));
    taps('reg.right');
    expect(theDriver()->privateDetails->national_id)->toBe('100000000001')
        ->and(theDriver()->readings()->sole()->corrected)->toBe(['national_id']);
});

it('takes a doubtful row as right, or leaves it empty, with a tap', function () {
    $this->reader->change = ['wife_name' => '', 'chassis_no' => 'TEST001'];
    $this->reader->problems = ['wife_name' => 'unreadable', 'chassis_no' => 'check'];
    sendsPhoto();
    expect($first = botAnswer())->buttons->toContain('reg.empty:wife_name');
    taps('reg.empty:wife_name');
    expect($second = botAnswer())->buttons->toContain('reg.keep:chassis_no');
    taps('reg.keep:chassis_no');
    expect(botAnswer())->text->toStartWith(__('bot.check'));
    taps('reg.right');
    expect(theDriver()->refresh()->vehicle->chassis_no)->toBe('TEST001');
});

it('asks for a better photo when many rows are unclear, or lets the driver type', function () {
    $this->reader->problems = ['full_name' => 'check', 'make' => 'check', 'colour' => 'check', 'phone' => 'check'];
    sendsPhoto();
    expect(botAnswer())->text->toContain('4')->buttons->toBe(['reg.type', 'human']);

    taps('reg.type');
    expect(botAnswer())->buttons->toContain('reg.keep:full_name');
    taps('reg.keep:full_name');
    expect(botAnswer())->buttons->toContain('reg.keep:make');

    // Few doubts are left, so a photo may be anything: also a better one of the form.
    $this->reader->problems = [];
    sendsPhoto();
    expect(botAnswer())->text->toBe(__('bot.which_paper'))->buttons->toContain('reg.paper:driver_form:'.photoKey());
    taps('reg.paper:driver_form:'.photoKey());
    expect(botAnswer())->text->toStartWith(__('bot.check'));
});

it('lets the driver correct any row from a list', function () {
    sendsPhoto();
    taps('reg.wrong');
    botSaid();
    taps('reg.wrong:1');
    expect($page = botAnswer())->buttons->toHaveCount(10)->and(array_slice($page['buttons'], 8))->toBe(['reg.wrong:2', 'reg.wrong:0']);
    taps('reg.wrong:2');
    expect($last = botAnswer())->buttons->toHaveCount(10)->and(end($last['buttons']))->toBe('reg.wrong:1');

    taps('reg.fix:birth_date');
    expect(botAnswer())->text->toContain(__('bot.write_date'));
    writes('٥/٨/١٩٨٠');
    expect(botAnswer())->text->toContain('05/08/1980');
    taps('reg.fix:governorate');
    botSaid();
    writes('بغداد');
    expect(botAnswer())->text->toContain('بغداد');
    taps('reg.right');
    expect(theDriver())->birth_date->format('Y-m-d')->toBe('1980-08-05')->governorate->value->toBe('baghdad');
});

it('says what is wrong with the photo', function (Closure $break, string $says) {
    $break($this->reader);
    sendsPhoto();
    expect(botAnswer())->text->toBe(__($says));
    expect(theDriver()->document(DriverDocument::DriverForm))->not->toBeNull();

    [$this->reader->ready, $this->reader->failure, $this->reader->found] = [true, null, true];
    sendsPhoto();
    expect(botAnswer())->text->toStartWith(__('bot.check'));
})->with([
    'not the form' => [fn ($reader) => $reader->found = false, 'bot.not_the_form'],
    'nothing to read' => [fn ($reader) => $reader->failure = new PaperNotRead('no usable answer: refusal'), 'bot.not_read'],
]);

it('gives the form to staff when a new photo would not help, and goes on with the rest', function (Closure $break) {
    demoCatalogue();
    $staff = staff();
    $break($this->reader);
    sendsPhoto();
    expect($said = botAnswer())->text->toBe(__('bot.read_by_staff')."\n\n".__('bot.carries'))
        ->and(WhatsAppConversation::query()->sole()->needs_person_at)->not->toBeNull()
        ->and($staff->notifications()->sole()->data['title'])->toContain('+9647700000001');

    taps('reg.carry:all');
    expect(botAnswer()['text'])->toEndWith(__('bot.goes'));
    taps('reg.go:in');
    expect(botAnswer()['text'])->toStartWith(__('bot.read_by_staff'))->and(theDriver()->status)->toBe(DriverStatus::Draft);

    // Staff write what is on the photo; the driver only sends it.
    $full = Driver::factory()->complete(DriverStatus::Draft)->create();
    chatDriver()->update([...$full->only(['full_name', 'birth_date', 'governorate']), 'vehicle_id' => $full->vehicle_id]);
    chatDriver()->privateDetails()->updateOrCreate([], ['national_id' => '100000009999', 'address' => 'بغداد']);
    writes('شنو صار');
    expect(botAnswer()['text'])->toBe(__('bot.ready'));
    taps('reg.send');
    expect(chatDriver()->status)->toBe(DriverStatus::Submitted);
})->with([
    'no provider' => [fn ($reader) => $reader->ready = false],
    'key refused' => [fn ($reader) => $reader->failure = new PaperNotRead('key refused (401)')],
    'provider down' => [fn ($reader) => $reader->failure = new PaperNotRead('provider not reachable')],
]);

it('keeps every photo of an album and takes each for what the driver says', function () {
    registers();
    foreach (['photo-1', 'photo-2', 'photo-3'] as $photo) {
        fromWhatsApp(['type' => 'image', 'image' => ['id' => $photo, 'mime_type' => 'image/jpeg']], id: "wamid.{$photo}");
    }
    $asked = botSaid();
    expect($asked)->toHaveCount(3)->and(array_map(fn ($said) => $said['raw']['context']['message_id'], $asked))->toBe(['wamid.photo-1', 'wamid.photo-2', 'wamid.photo-3']);

    taps('reg.paper:passport:'.photoKey('photo-3'));
    taps('reg.paper:national_id_front:'.photoKey('photo-1'));
    taps('reg.skip:'.photoKey('photo-2'));
    botSaid();
    expect(theDriver()->document(DriverDocument::Passport))->not->toBeNull()
        ->and(theDriver()->document(DriverDocument::NationalIdFront))->not->toBeNull()
        ->and(WhatsAppConversation::query()->sole()->state)->toBe(['as' => 'driver']);

    // The same tap again, and one for a photo that is gone.
    taps('reg.paper:passport:'.photoKey('photo-3'));
    expect(botAnswer()['text'])->toBe(__('bot.paper_saved', ['paper' => __('logistics.documents.passport')]));
    taps('reg.paper:truck_insurance:'.photoKey('photo-2'));
    expect(botAnswer()['text'])->toBe(__('bot.photo_again'));
});

it('asks what the second photo is while the form is being read or checked', function () {
    sendsPhoto();
    botSaid();
    sendsPhoto(photo: 'photo-2');
    expect(botAnswer())->text->toBe(__('bot.which_paper'))->buttons->toContain('reg.paper:driver_form:'.photoKey('photo-2'));
    taps('reg.paper:driving_licence:'.photoKey('photo-2'));
    expect(botAnswer()['text'])->toStartWith(__('bot.paper_saved', ['paper' => __('logistics.documents.driving_licence')]))->toContain(__('bot.check'));

    theDriver()->readings()->where('document', DriverDocument::DriverForm)->update(['status' => 'queued', 'values' => null]);
    sendsPhoto(photo: 'photo-3');
    expect(botAnswer()['text'])->toBe(__('bot.which_paper'));
});

it('forgets the paper the driver named an hour ago', function () {
    registers();
    taps('reg.paper:passport');
    $this->travel(2)->hours();
    botSaid();
    sendsPhoto();
    expect(botAnswer()['text'])->toBe(__('bot.which_paper'))->and(theDriver()->document(DriverDocument::Passport))->toBeNull();
});

it('takes a new photo of a paper that has run out, and tells staff', function () {
    $staff = staff();
    $driver = Driver::factory()->complete(DriverStatus::Approved)->create();
    $driver->user->update(['phone_e164' => '+9647700000001']);
    $photo = UploadedFile::fake()->image('paper.jpg')->getContent();
    $driver->addMediaFromString($photo)->usingFileName('paper.jpg')->toMediaCollection('vehicle_registration');
    $driver->vehicle->update(['registration_expires_on' => now()->addMonths(3)]);
    taps('reg.papers');
    expect(botAnswer()['buttons'])->not->toContain('reg.paper:vehicle_registration');

    $this->travel(4)->months();
    taps('reg.papers');
    expect(botAnswer()['buttons'])->toContain('reg.paper:vehicle_registration');
    taps('reg.paper:vehicle_registration');
    sendsPhoto();
    expect(collect(botSaid())->last()['text'])->toBe(__('bot.paper_renewed', ['paper' => __('logistics.documents.vehicle_registration')]))
        ->and($staff->notifications()->sole()->data['title'])->toContain($driver->full_name);

    // Once: the photo is of the new paper now.
    taps('reg.papers');
    expect(botAnswer()['buttons'])->not->toContain('reg.paper:vehicle_registration');
});

it('hears a person asked for, a greeting and a load while a question is open', function () {
    $this->reader->change = ['governorate' => 'هناك', 'address' => ''];
    sendsPhoto();
    expect(botAnswer()['text'])->toContain(__('bot.which_governorate'))->not->toContain('governorate');
    writes('كوكب آخر');
    expect(botAnswer()['text'])->toContain(__('bot.which_governorate'))->not->toContain('governorate');
    writes('السلام عليكم');
    expect(botAnswer()['text'])->toContain(__('bot.rows.governorate'));
    writes('أريد النقلة 125');
    expect(botAnswer()['text'])->toContain(__('bot.loads.register_first'), __('bot.rows.governorate'));
    writes('موظف');
    expect(botAnswer()['text'])->toContain(__('bot.help.asked'));
    writes('بغداد');
    expect(theDriver()->readings()->sole()->values['governorate'])->toBe('baghdad');
});

it('asks for the photo again when it cannot be opened', function () {
    Http::swap(new Factory);
    Http::fake([
        'graph.facebook.com/*/messages' => fn () => Http::response(['messages' => [['id' => 'wamid.out.'.uniqid()]]]),
        'graph.facebook.com/*/photo-*' => Http::response(['url' => 'https://lookaside.fbsbx.com/photo']),
        'lookaside.fbsbx.com/*' => Http::response('this is not a photo'),
    ]);
    sendsPhoto();
    expect(botAnswer())->text->toBe(__('bot.photo_again'));
});

it('sends the token only to Meta when it fetches a photo', function () {
    Http::swap(new Factory);
    Http::fake(['graph.facebook.com/*/messages' => fn () => Http::response(['messages' => [['id' => 'wamid.out.'.uniqid()]]]), 'graph.facebook.com/*/photo-*' => Http::response(['url' => 'https://fbsbx.com.example.org/photo'])]);
    sendsPhoto();
    Http::assertNotSent(fn ($request) => str_contains($request->url(), 'example.org'));
    expect(botAnswer())->text->toBe(__('bot.photo_again'));
});

it('sends a driver whose numbers are already with us to a person', function () {
    Driver::factory()->complete(DriverStatus::Approved)->create()->privateDetails->update(['national_id' => '100000000001']);
    sendsPhoto();
    expect(botAnswer())->text->toContain(__('bot.taken'))->buttons->toBe(['human']);
    writes('100000000001');
    expect(botAnswer())->text->toContain(__('bot.help.taken'));
});

it('takes the optional papers now, later or never', function () {
    registers();
    taps('reg.papers');
    // The truck on the form belongs to someone else, so the owner's permission is one of them.
    expect($papers = botAnswer())->buttons->toBe(['reg.paper:national_id_front', 'reg.paper:national_id_back', 'reg.paper:driving_licence', 'reg.paper:vehicle_registration', 'reg.paper:passport', 'reg.paper:truck_insurance', 'reg.paper:owner_permission', 'reg.skip']);

    // Named first, then photographed.
    taps('reg.paper:driving_licence');
    expect(botAnswer())->text->toBe(__('bot.send_paper', ['paper' => __('logistics.documents.driving_licence')]));
    sendsPhoto();
    expect(botAnswer())->text->toContain(__('logistics.documents.driving_licence'));
    expect(theDriver()->privateDetails->licence_no)->toBe('TEST1234');

    // Photographed first, then named.
    sendsPhoto();
    expect(botAnswer())->text->toBe(__('bot.which_paper'))->buttons->not->toContain('reg.paper:driving_licence:'.photoKey());
    taps('reg.paper:passport:'.photoKey());
    botSaid();
    expect(theDriver()->document(DriverDocument::Passport))->not->toBeNull()->and(theDriver()->status)->toBe(DriverStatus::Submitted);

    sendsPhoto();
    botSaid();
    taps('reg.skip:'.photoKey());
    expect(botAnswer())->text->toBe(__('bot.submitted_wait'));
    expect(WhatsAppConversation::query()->sole()->state)->toBe(['as' => 'driver']);
});

it('sends a file back for a correction and takes the new form', function () {
    registers();
    app(ReviewDriver::class)->reject(theDriver(), staff(), 'السنوية غير واضحة');
    expect(botAnswer())->text->toContain('السنوية غير واضحة')->buttons->toBe(['reg.fix', 'human']);

    writes('زين');
    expect(botAnswer())->text->toContain('السنوية غير واضحة');
    taps('reg.fix');
    expect(botAnswer())->text->toBe(__('bot.send_form_again'));
    sendsPhoto();
    expect(botAnswer())->text->toStartWith(__('bot.check'));
    taps('reg.right');
    expect(botAnswer())->text->toStartWith(__('bot.submitted'))->and(theDriver()->status)->toBe(DriverStatus::Submitted);
});

it('tells the driver they were approved: a reply within a day, a template after it', function (int $hours, string $kind, string $category) {
    registers();
    $this->travel($hours)->hours();
    $driver = theDriver();
    app(ReviewDriver::class)->approve($driver, staff());
    $said = botAnswer();
    $message = WhatsAppMessage::query()->latest('id')->first();

    expect($said['raw']['type'])->toBe($kind)->and($kind === 'template' ? $said['raw']['template']['components'][1]['parameters'][0]['payload'] : $said['buttons'][0])->toBe('load.list')->and($message->category)->toBe($category)->and($message->body)->toContain('سائق تجريبي أول المثال');
    event(new DriverReviewed($driver->refresh()));
    expect(botSaid())->toBe([]);
})->with([[1, 'interactive', 'service'], [30, 'template', 'utility']]);

it('says nothing to a driver who uses only the app', function () {
    app(ReviewDriver::class)->approve(Driver::factory()->complete(DriverStatus::Submitted)->create(), staff());
    expect(botSaid())->toBe([]);
});

it('continues a file started in the app, and is not sent without the driver', function () {
    $driver = Driver::factory()->complete(DriverStatus::Draft)->create();
    $driver->user->update(['phone_e164' => '+9647700000001']);
    $driver->addMediaFromString(UploadedFile::fake()->image('form.jpg')->getContent())->usingFileName('form.jpg')->toMediaCollection('driver_form');
    writes('هلا');
    expect(botAnswer())->text->toBe(__('bot.ready'))->and($driver->refresh()->status)->toBe(DriverStatus::Draft);
    taps('reg.send');
    expect(botAnswer())->text->toStartWith(__('bot.submitted'))->and($driver->refresh()->status)->toBe(DriverStatus::Submitted);
});

it('does not come back to a photo nobody could read when the details were typed in the app', function () {
    $driver = Driver::factory()->complete(DriverStatus::Draft)->create();
    $driver->user->update(['phone_e164' => '+9647700000001']);
    $photo = $driver->addMediaFromString(UploadedFile::fake()->image('form.jpg')->getContent())->usingFileName('form.jpg')->toMediaCollection('driver_form');
    $driver->readings()->create(['media_id' => $photo->id, 'document' => DriverDocument::DriverForm, 'status' => ReadingStatus::Failed, 'reason' => 'not set up']);
    writes('هلا');
    expect(botAnswer())->text->toBe(__('bot.ready'));
    taps('reg.send');
    botSaid();

    $this->travel(1)->hours();
    app(ReviewDriver::class)->reject($driver->refresh(), staff(), 'السنوية غير واضحة');
    expect(botAnswer())->text->toContain('السنوية غير واضحة');
    writes('زين');
    expect(botAnswer())->text->toContain('السنوية غير واضحة');

    // A photo sent after the decision is another matter: they should know it was not read.
    $this->travel(1)->hours();
    $driver->readings()->sole()->update(['reason' => 'no usable answer', 'updated_at' => now()]);
    writes('وصلت؟');
    expect(botAnswer())->text->toBe(__('bot.not_read'));
});

it('answers an old button with where the driver is now', function (string $button) {
    registers();
    taps($button);
    expect(botAnswer())->text->toBe(__('bot.submitted_wait'))->and(theDriver()->status)->toBe(DriverStatus::Submitted);
})->with(['reg.right', 'reg.go:in', 'reg.fix:national_id', 'reg.send', 'reg.unknown', 'gone.for:good', 'reg.paper:driver_form']);

it('speaks the driver\'s language', function () {
    registers();
    theDriver()->user->update(['locale' => 'en']);
    writes('hello');
    expect(botAnswer())->text->toBe(__('bot.submitted_wait', [], 'en'));
});

it('writes no ID number and no private text where staff or logs can read it', function () {
    $this->reader->change = ['national_id' => '10000000001'];
    sendsPhoto();
    writes('100000000001');
    taps('reg.right');
    $seen = WhatsAppMessage::query()->get()->map(fn ($message) => json_encode([$message->body, $message->payload, $message->error], JSON_UNESCAPED_UNICODE))->implode(' ')
        .json_encode(WhatsAppConversation::query()->pluck('state'));
    expect($seen)->not->toContain('100000000001')->not->toContain('10000000001')->not->toContain('أم تجريبية');
});

it('registers a Syrian driver without a question about Iraqi numbers', function () {
    $this->reader->change = ['governorate' => 'دمشق', 'national_id' => '01020000001', 'plate_number' => '900001_81', 'plate_letter' => '', 'plate_region_code' => ''];
    $this->reader->problems = ['national_id' => 'check', 'governorate' => 'missing', 'plate_number' => 'check', 'plate_letter' => 'missing', 'plate_region_code' => 'missing'];
    sendsPhoto();
    expect(botAnswer())->text->toBe(__('bot.from'))->buttons->toBe(['reg.from:IRQ', 'reg.from:SYR']);
    taps('reg.from:XXX');
    expect(botAnswer())->text->toBe(__('bot.from'));

    taps('reg.from:SYR');
    expect(botAnswer())->text->toStartWith(__('bot.check'));
    taps('reg.right');
    // Their truck is a flatbed: no question about it.
    expect(botAnswer())->text->toBe(__('bot.carries'));
    taps('reg.carry:all');
    expect(botAnswer())->text->toBe(__('bot.goes'));
    taps('reg.go:both');
    expect(botAnswer())->text->toStartWith(__('bot.submitted'))
        ->and(theDriver())->status->toBe(DriverStatus::Submitted)->country_iso3->toBe('SYR')
        ->and(theDriver()->vehicle)->body->toBe(TruckBody::Flatbed)->plate_country_iso3->toBe('SYR');
});

it('asks an Iraqi driver with unclear numbers once where they are from', function () {
    $this->reader->change = ['national_id' => '1', 'plate_letter' => ''];
    $this->reader->problems = ['national_id' => 'check', 'plate_letter' => 'missing'];
    sendsPhoto();
    expect(botAnswer())->text->toBe(__('bot.from'));
    taps('reg.from:IRQ');
    expect(botAnswer())->text->toContain(__('bot.rows.national_id'));
    writes('100000000001');
    expect(botAnswer())->text->toContain(__('bot.rows.plate_letter'));
});
