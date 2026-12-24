<?php

/*
 * Customs clearance (ADR 0018): the file of each truck at the border, its papers, the broker's
 * account and what the driver sees. Every name and number here is invented.
 */

use App\Customs\AddPaper;
use App\Customs\AskDriver;
use App\Customs\Declaration;
use App\Customs\MoveClearance;
use App\Customs\OpenClearance;
use App\Customs\Pack;
use App\Customs\RemovePaper;
use App\Customs\Report;
use App\Customs\UpdateClearance;
use App\Enums\ClearanceStatus;
use App\Enums\CustomsDirection;
use App\Enums\CustomsPaperKind;
use App\Enums\DriverDocument;
use App\Enums\OrganizationStatus;
use App\Enums\Refusal;
use App\Enums\ShipmentEventType;
use App\Enums\ShipmentStatus;
use App\Enums\Source;
use App\Livewire\Account\Clearance;
use App\Livewire\Account\Clearances;
use App\Loads\AcceptLoad;
use App\Models\CustomsPaper;
use App\Models\Driver;
use App\Models\Load;
use App\Models\Order;
use App\Models\Organization;
use App\Models\Page;
use App\Models\Shipment;
use App\Models\Site;
use App\Models\User;
use App\Shipments\CancelShipment;
use App\Shipments\LateTrips;
use App\Shipments\MoveShipment;
use App\Shipments\TripRules;
use App\Support\Origin;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\QueryException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use OpenSpout\Reader\XLSX\Reader;
use Spatie\Activitylog\Models\Activity;

beforeEach(function () {
    $this->refreshApplicationWithLocale('ar');
    openPhoneLogin();
    Storage::fake('local');
    $this->office = Origin::staff(User::factory()->create());
});

// The file and the trip.

it('opens a file by itself when a driver takes a trip across a border we know', function () {
    $border = borderTrip()->border;
    $broker = broker();
    customsSettings(['broker_id' => $broker->id, 'usual_usd' => '350.00']);
    $load = Load::factory()->open(2)->create(['border_site_id' => $border->id, 'destination_site_id' => Site::factory()->create(['country_iso3' => 'JOR'])->id]);
    $driver = driverFor($load);
    $trip = app(AcceptLoad::class)($load, $driver, asDriver($driver))->shipment;

    $clearance = $trip->clearances()->sole();
    expect($trip->border_site_id)->toBe($border->id)
        ->and($clearance->status)->toBe(ClearanceStatus::Collecting)->and($clearance->direction)->toBe(CustomsDirection::Export)
        ->and($clearance->broker_id)->toBe($broker->id)->and($clearance->usual_usd)->toBe('350.00')
        ->and($trip->events()->where('type', ShipmentEventType::Customs)->value('note'))->toBe($border->name);
});

it('opens none without a border, inside the country, or twice', function () {
    $load = Load::factory()->open(2)->create();
    $driver = driverFor($load);
    expect(app(AcceptLoad::class)($load, $driver, asDriver($driver))->shipment->clearances()->count())->toBe(0);

    $border = borderTrip()->border;
    $home = Shipment::factory()->driven()->create(['destination_site_id' => Site::factory()->create()->id]);
    $open = app(OpenClearance::class);
    expect(refusal(fn () => $open($home, $border, $this->office)))->toBe(Refusal::NoBorder);

    $trip = borderTrip();
    $first = $open($trip, $border, $this->office);
    expect($open($trip, $border, $this->office)->id)->toBe($first->id)
        ->and($open($trip, $border, $this->office, CustomsDirection::Transit)->id)->not->toBe($first->id);

    $over = borderTrip(ShipmentStatus::Closed);
    expect(refusal(fn () => $open($over, $border, $this->office)))->toBe(Refusal::WrongStep);
});

it('leaves a file to us when the broker in the settings no longer works with us', function () {
    $broker = broker(['status' => OrganizationStatus::Suspended]);
    customsSettings(['broker_id' => $broker->id]);

    expect(customsFile()->broker_id)->toBeNull();
});

it('goes through its steps and keeps what customs said', function () {
    $clearance = customsFile();
    $move = app(MoveClearance::class);

    expect(refusal(fn () => $move->ask($clearance, $this->office, 'سؤال')))->toBe(Refusal::WrongStep)
        ->and(refusal(fn () => $move->clear($clearance, $this->office)))->toBe(Refusal::NeedsDeclaration);

    $clearance = $move->submit($clearance, $this->office, ' D-100 ');
    expect($clearance->declaration_no)->toBe('D-100')->and($clearance->submitted_at)->not->toBeNull();
    $clearance = $move->ask($clearance, $this->office, 'شهادة المنشأ غير واضحة');
    expect($clearance->remark)->toBe('شهادة المنشأ غير واضحة');
    $clearance = $move->submit($clearance, $this->office, 'D-100');
    expect($clearance->remark)->toBeNull();
    $clearance = $move->reject($clearance, $this->office, 'رقم السيارة خطأ');
    $clearance = $move->submit($clearance, $this->office, 'D-101');
    $clearance = $move->clear($clearance, $this->office, null, '150.00');

    expect($clearance->status)->toBe(ClearanceStatus::Cleared)->and($clearance->declaration_no)->toBe('D-101')->and($clearance->fee_usd)->toBe('150.00')->and($clearance->cleared_at)->not->toBeNull()
        ->and($clearance->shipment->events()->where('type', ShipmentEventType::Customs)->pluck('note')->all())->toContain('الكمرك يطلب شيئاً · شهادة المنشأ غير واضحة', 'رُفضت · رقم السيارة خطأ', 'خلصت');
});

it('keeps numbers typed with Arabic digits in Latin ones, so that they are found', function () {
    $clearance = app(MoveClearance::class)->submit(customsFile(), $this->office, 'ت-٠٠١٢٣');
    expect($clearance->declaration_no)->toBe('ت-00123')
        ->and(app(UpdateClearance::class)($clearance, $this->office, ['declaration_no' => '٠٤٥'])->declaration_no)->toBe('045')
        ->and(app(MoveClearance::class)->clear($clearance, $this->office, '٠٤٦')->declaration_no)->toBe('046')
        ->and(app(AddPaper::class)($clearance, CustomsPaperKind::Invoice, pdf(), $this->office, '٠٠٧')->number)->toBe('007');
});

it('takes a step only once for one press of a button', function () {
    $clearance = customsFile();
    $by = new Origin(User::factory()->create(), Source::Company, 'one-press');
    app(MoveClearance::class)->submit($clearance, $by, 'D-1');
    app(MoveClearance::class)->submit($clearance, $by, 'D-1');

    expect($clearance->shipment->events()->where('note', 'like', 'قُدّمت%')->count())->toBe(1);
});

it('does not say "saved" to a second declaration with another number', function () {
    $clearance = app(MoveClearance::class)->submit(customsFile(), $this->office, 'D-1');

    expect(app(MoveClearance::class)->submit($clearance, $this->office, 'D-1')->declaration_no)->toBe('D-1')
        ->and(refusal(fn () => app(MoveClearance::class)->submit($clearance, $this->office, 'D-2')))->toBe(Refusal::WrongStep);
});

it('lets only our staff take back "cleared"', function () {
    $clearance = customsFile();
    $move = app(MoveClearance::class);
    $move->clear($clearance, $this->office, 'D-1', '100.00');
    $broker = new Origin(User::factory()->create(), Source::Company);

    expect(refusal(fn () => $move->submit($clearance, $broker, 'D-1')))->toBe(Refusal::CustomsDone);
    $again = $move->submit($clearance, $this->office, 'D-1');
    expect($again->status)->toBe(ClearanceStatus::Submitted)->and($again->cleared_at)->toBeNull()->and($again->savedUsd())->toBeNull();
});

it('moves the truck on when its papers are cleared at the border, whichever comes first', function () {
    $move = app(MoveClearance::class);
    $drive = app(MoveShipment::class);

    // The truck waits for the papers.
    $waiting = borderTrip(ShipmentStatus::AtLoading);
    giveCertificate($waiting);
    $drive($waiting->refresh(), ShipmentStatus::AtBorder, $this->office);
    $move->clear(customsFile($waiting), $this->office, 'D-1');
    expect($waiting->refresh()->status)->toBe(ShipmentStatus::CustomsCleared);

    // The papers wait for the truck.
    $coming = borderTrip(ShipmentStatus::AtLoading);
    giveCertificate($coming);
    $move->clear(customsFile($coming), $this->office, 'D-2');
    expect($coming->refresh()->status)->toBe(ShipmentStatus::Loaded);
    $drive($coming, ShipmentStatus::AtBorder, $this->office);
    expect($coming->refresh()->status)->toBe(ShipmentStatus::CustomsCleared)->and(TripRules::next($coming))->toBe(ShipmentStatus::InTransit);

    // It drove on already.
    $gone = borderTrip(ShipmentStatus::InTransit);
    $move->clear(customsFile($gone), $this->office, 'D-3');
    expect($gone->refresh()->status)->toBe(ShipmentStatus::InTransit);
});

it('does not move a truck for a transit file, or a truck on its way in', function () {
    $trip = borderTrip(ShipmentStatus::AtBorder);
    $transit = app(OpenClearance::class)($trip, $trip->border, $this->office, CustomsDirection::Transit);
    app(MoveClearance::class)->clear($transit, $this->office, 'T-1');

    expect($trip->refresh()->status)->toBe(ShipmentStatus::AtBorder);
});

it('shows the customs stage only on roads with a known border', function () {
    expect(TripRules::stages(borderTrip()))->toContain(ShipmentStatus::CustomsCleared)
        ->and(TripRules::stages(Shipment::factory()->driven()->create()))->not->toContain(ShipmentStatus::CustomsCleared);
});

it('closes the file of a cancelled trip and tells the office to withdraw what was declared', function () {
    $boss = staff('admin');
    $trip = borderTrip(ShipmentStatus::Assigned);
    $clearance = customsFile($trip);
    app(MoveClearance::class)->submit($clearance, $this->office, 'D-9');
    app(CancelShipment::class)($trip, $this->office, 'تأجلت الطلبية');

    expect($clearance->refresh()->status)->toBe(ClearanceStatus::Cancelled)
        ->and($boss->notifications()->get()->pluck('data.title')->implode(' '))->toContain($trip->tracking_no);
});

it('does not take a step in the office for news from the truck', function () {
    $trip = borderTrip(ShipmentStatus::AtBorder);
    $trip->events()->update(['occurred_at' => now()->subDays(3)]);
    $trip->locations()->delete();
    $clearance = customsFile($trip);
    app(MoveClearance::class)->submit($clearance, $this->office, 'D-1');
    $late = Shipment::query();
    app(LateTrips::class)->only($late);

    expect($late->pluck('id'))->toContain($trip->id);
});

// The papers.

it('collects the papers of the order, the truck, the trip and the driver', function () {
    $order = Order::factory()->create();
    $trip = borderTrip(ShipmentStatus::AtLoading, ['order_id' => $order->id]);
    $clearance = customsFile($trip);
    $pack = fn (): Pack => new Pack($clearance->fresh(Pack::RELATIONS));
    expect($pack()->count())->toBe('0 / 9')->and($pack()->missing())->toHaveCount(9);

    $add = app(AddPaper::class);
    $add($clearance, CustomsPaperKind::Invoice, pdf(), $this->office, 'INV-1');
    $add($clearance, CustomsPaperKind::Origin, pdf(), $this->office, forOrder: true);
    $add($clearance, CustomsPaperKind::Contract, UploadedFile::fake()->image('contract.jpg', 900, 1200), $this->office);
    giveCertificate($trip, ['number' => 'B-7']);
    driverPhoto($trip->driver, DriverDocument::Passport);

    $items = $pack()->items->keyBy(fn ($item): string => $item->kind->value);
    expect($pack()->count())->toBe('4 / 9')
        ->and($items['invoice']->number)->toBe('INV-1')->and($items['invoice']->from)->toBe('truck')
        ->and($items['origin']->from)->toBe('order')
        ->and($items['contract']->isWanted)->toBeFalse()->and($items['contract']->isThere())->toBeTrue()
        ->and($items['certificate']->isKnown)->toBeTrue()->and($items['certificate']->number)->toBe('B-7')
        ->and($items['passport']->files)->toHaveCount(1)
        ->and($items['driving_licence']->isMissing())->toBeTrue();

    // Another truck of the order has the order's paper, and not this truck's.
    $second = new Pack(customsFile(borderTrip(ShipmentStatus::AtLoading, ['order_id' => $order->id]))->load(Pack::RELATIONS));
    expect($second->count())->toBe('1 / 9')->and($second->items->firstWhere('kind', CustomsPaperKind::Origin)->isThere())->toBeTrue();
});

it('takes PDFs and photos only, and an order\'s paper only for a truck with an order', function () {
    $clearance = customsFile();
    $add = app(AddPaper::class);

    expect(fn () => $add($clearance, CustomsPaperKind::Invoice, UploadedFile::fake()->createWithContent('page.pdf', '<html><script>alert(1)</script></html>'), $this->office))->toThrow(ValidationException::class)
        ->and(refusal(fn () => $add($clearance, CustomsPaperKind::Invoice, pdf(), $this->office, forOrder: true)))->toBe(Refusal::NoOrder)
        ->and(fn () => $add($clearance, CustomsPaperKind::Passport, pdf(), $this->office))->toThrow(LogicException::class)
        ->and(CustomsPaper::query()->count())->toBe(0);
});

it('keeps a paper for a truck or for an order, never both or neither', function () {
    expect(fn () => DB::table('customs_papers')->insert(['kind' => 'invoice', 'source' => 'admin']))->toThrow(QueryException::class);
});

it('says what is known for the declaration, and leaves out the driver\'s numbers when asked', function () {
    $order = Order::factory()->create(['reference' => 'ORD-TEST']);
    $order->merchant->update(['name' => 'شركة المستلم']);
    $trip = borderTrip(ShipmentStatus::AtLoading, ['order_id' => $order->id, 'trailer_plate' => '55555 تجريبي']);
    $trip->product->update(['hs_code' => '2713.20']);
    giveCertificate($trip, ['number' => 'B-8', 'netKg' => 33810, 'seals' => ['00881', '00882']]);
    $trip->driver->privateDetails->update(['passport_no' => 'T0000001']);
    $clearance = customsFile($trip)->load(Declaration::RELATIONS);

    $facts = Declaration::of($clearance, 'en');
    expect($facts)->toMatchArray(['consignee' => 'شركة المستلم', 'hs_code' => '2713.20', 'net_kg' => 33810, 'certificate_no' => 'B-8', 'seals' => ['00881', '00882'], 'passport_no' => 'T0000001', 'direction' => 'Export', 'country' => 'Jordan'])
        ->and(Declaration::of($clearance, 'en', withDriver: false))->not->toHaveKeys(['passport_no', 'licence_no', 'driver', 'registration_no']);
});

it('asks the driver once a day for the photos only they can take', function () {
    $clearance = customsFile();
    $ask = app(AskDriver::class);

    expect($ask($clearance))->toBeTrue()->and($ask($clearance->fresh()))->toBeTrue();
    $news = $clearance->shipment->driver->user->notifications()->get()->where('data.kind', 'customs_papers');
    expect($news)->toHaveCount(1)->and($news->first()->data['link'])->toBe('#file')->and($news->first()->data['words']['en']['text'])->toContain('passport');

    foreach ([DriverDocument::Passport, DriverDocument::DrivingLicence, DriverDocument::VehicleRegistration] as $document) {
        driverPhoto($clearance->shipment->driver, $document);
    }
    expect($ask($clearance->fresh()))->toBeFalse();
});

// Money.

it('counts what clearing trucks ourselves saves', function () {
    customsSettings(['usual_usd' => '350.00']);
    $move = app(MoveClearance::class);
    $first = $move->clear(customsFile(), $this->office, 'D-1', '150.00');
    $move->clear(customsFile(), $this->office, 'D-2', '170.50');
    // The bill comes later: cleared, but not in the sums.
    $third = $move->clear(customsFile(), $this->office, 'D-3');
    customsFile();
    expect($first->savedUsd())->toBe('200.00')->and($third->savedUsd())->toBeNull();

    // A new price before does not change old files.
    customsSettings(['usual_usd' => '500.00']);
    $year = Report::thisYear();
    expect([$year->open, $year->cleared, $year->billed, $year->fees, $year->compared, $year->saving])->toBe([1, 3, 2, '320.50', 2, '379.50']);

    app(UpdateClearance::class)($third, $this->office, ['fee_usd' => '100.00']);
    expect(Report::thisYear()->saving)->toBe('629.50')
        ->and($third->shipment->events()->where('type', ShipmentEventType::Customs)->reorder('id', 'desc')->value('note'))->toBe('كلفة التخليص (دولار): 100.00');
});

it('counts the time from the declaration, also when customs asked for something in between', function () {
    $move = app(MoveClearance::class);
    $by = fn (): Origin => Origin::staff($this->office->user);
    $clearance = $move->submit(customsFile(), $by(), 'D-1');
    $this->travel(20)->hours();
    $move->ask($clearance, $by(), 'سؤال');
    $this->travel(27)->hours();
    $move->submit($clearance, $by(), 'D-1');
    $this->travel(1)->hours();
    $move->clear($clearance, $by());
    expect(Report::thisYear()->hours)->toBe(48.0);

    // Pressed by mistake: it is cleared later, and the wait has been longer.
    $move->submit($clearance, $by(), 'D-1');
    $this->travel(2)->hours();
    $move->clear($clearance, $by());
    expect(Report::thisYear()->hours)->toBe(50.0);

    // A refused declaration is over; the next one begins its own time.
    $again = $move->submit(customsFile(), $by(), 'D-2');
    $move->reject($again, $by(), 'خطأ');
    $this->travel(5)->hours();
    expect($move->submit($again, $by(), 'D-3')->submitted_at->diffInHours(now()))->toBeLessThan(1);
});

// The broker.

it('gives a broker its own files, the truck at the border first', function () {
    $broker = broker();
    $road = customsFile(borderTrip(ShipmentStatus::Loaded, ['plate' => 'ROAD-1']), $broker);
    $border = customsFile(borderTrip(ShipmentStatus::AtBorder, ['plate' => 'BORDER-1']), $broker);
    $theirs = customsFile(borderTrip(ShipmentStatus::AtBorder, ['plate' => 'OTHER-1']), broker());
    $done = customsFile(borderTrip(ShipmentStatus::InTransit, ['plate' => 'DONE-1']), $broker);
    app(MoveClearance::class)->clear($done, $this->office, 'D-1');
    asPartner($broker);

    $this->get(route('account'))->assertRedirect(route('account.page', [$broker, 'clearances']));
    $this->get(route('account.page', [$broker, 'clearances']))->assertOk()->assertSeeInOrder(['BORDER-1', 'ROAD-1', 'DONE-1'])->assertDontSee('OTHER-1');
    $this->get(route('account.clearance', [$broker, $border->id]))->assertOk()->assertSee('BORDER-1');
    foreach (['account.clearance', 'account.customs-pack'] as $route) {
        $this->get(route($route, [$broker, $theirs->id]))->assertNotFound();
    }
    foreach (['orders', 'loads', 'trucks'] as $page) {
        $this->get(route('account.page', [$broker, $page]))->assertNotFound();
    }

    // Another kind of company has no customs pages.
    $merchant = Organization::factory()->create();
    asPartner($merchant);
    $this->get(route('account.clearance', [$merchant, $road->id]))->assertNotFound();
    Livewire::test(Clearances::class, ['company' => $merchant])->assertForbidden();
});

it('lets the broker declare, ask and clear, and tells the driver', function () {
    $broker = broker();
    $boss = staff('admin');
    $trip = borderTrip(ShipmentStatus::Loaded);
    giveCertificate($trip);
    app(MoveShipment::class)($trip->refresh(), ShipmentStatus::AtBorder, $this->office);
    $clearance = customsFile($trip, $broker);
    asPartner($broker);
    $page = Livewire::test(Clearance::class, ['company' => $broker, 'clearance' => $clearance->id])->assertOk();

    $page->call('choose', 'submit')->call('save')->assertHasErrors('declarationNo');
    $page->set('declarationNo', 'D-500')->call('save')->assertHasNoErrors()->assertDispatched('toast', type: 'success')->assertSet('step', null);
    expect($clearance->refresh()->status)->toBe(ClearanceStatus::Submitted);

    $page->call('choose', 'ask')->set('text', 'نحتاج شهادة المنشأ الأصلية')->call('save')->assertHasNoErrors();
    expect($clearance->refresh()->remark)->toBe('نحتاج شهادة المنشأ الأصلية')
        ->and($boss->notifications()->get()->pluck('data.body')->implode(' '))->toContain('نحتاج شهادة المنشأ الأصلية');

    $page->call('choose', 'clear')->assertSet('declarationNo', 'D-500')->set('fee', 'abc')->call('save')->assertHasErrors('fee');
    $page->set('fee', '١٥٠')->call('save')->assertHasNoErrors()->assertDontSee('data-steps', false);
    expect($clearance->refresh()->status)->toBe(ClearanceStatus::Cleared)->and($clearance->fee_usd)->toBe('150.00')
        ->and($trip->refresh()->status)->toBe(ShipmentStatus::CustomsCleared)
        ->and($trip->driver->user->notifications()->get()->pluck('data.kind'))->toContain('customs_cleared')
        ->and($trip->events()->where('type', ShipmentEventType::Customs)->reorder('id', 'desc')->first()->source)->toBe(Source::Company);
});

it('takes the broker back to the list when the file was taken away while its page was open', function () {
    $broker = broker();
    $clearance = customsFile(broker: $broker);
    asPartner($broker);
    $page = Livewire::test(Clearance::class, ['company' => $broker, 'clearance' => $clearance->id])->assertOk();
    app(UpdateClearance::class)($clearance, $this->office, ['broker_id' => broker()->id]);

    $page->call('choose', 'submit')->assertStatus(302);
    expect($clearance->refresh()->status)->toBe(ClearanceStatus::Collecting);
});

it('never tells the broker what clearing cost before', function () {
    customsSettings(['usual_usd' => '7777.00']);
    $broker = broker();
    $clearance = customsFile(broker: $broker);
    asPartner($broker);

    expect($clearance->usual_usd)->toBe('7777.00');
    $this->get(route('account.clearance', [$broker, $clearance->id]))->assertOk()->assertDontSeeText(['7777', '7,777'])->assertDontSee('7777.00');
    $this->get(route('account.page', [$broker, 'clearances']))->assertOk()->assertDontSeeText(['7777', '7,777'])->assertDontSee('7777.00');
});

it('shows a broker the driver\'s papers only while the file is open, and logs each opening', function () {
    $broker = broker();
    $trip = borderTrip();
    driverPhoto($trip->driver, DriverDocument::Passport);
    $trip->driver->privateDetails->update(['passport_no' => 'T0000001']);
    $trip->vehicle->update(['registration_no' => 'REG-0042']);
    $clearance = customsFile($trip, $broker);
    $user = asPartner($broker);
    $passport = route('account.customs-paper', [$broker, $clearance->id, 'passport']);

    $this->get(route('account.clearance', [$broker, $clearance->id]))->assertSee(['T0000001', 'REG-0042'])->assertSee($passport, false);
    $response = $this->get($passport)->assertOk();
    expect($response->headers->get('Cache-Control'))->toContain('no-store')
        ->and(Activity::query()->where('log_name', 'customs')->where('causer_id', $user->id)->sole()->properties['document'])->toBe('passport');

    app(MoveClearance::class)->clear($clearance, $this->office, 'D-1');
    $this->get(route('account.clearance', [$broker, $clearance->id]))->assertOk()->assertDontSee(['T0000001', 'REG-0042'])->assertDontSee($passport, false);
    $this->get($passport)->assertNotFound();
});

it('lets a broker add papers, and delete only its own', function () {
    $broker = broker();
    $order = Order::factory()->create();
    $clearance = customsFile(borderTrip(ShipmentStatus::Loaded, ['order_id' => $order->id]), $broker);
    $ours = app(AddPaper::class)($clearance, CustomsPaperKind::Invoice, pdf(), $this->office);
    $shared = app(AddPaper::class)($clearance, CustomsPaperKind::Contract, pdf(), $this->office, forOrder: true);
    asPartner($broker);
    $page = Livewire::test(Clearance::class, ['company' => $broker, 'clearance' => $clearance->id]);

    $page->call('add')->assertHasErrors('file');
    $page->set('file', UploadedFile::fake()->createWithContent('x.pdf', 'not a pdf'))->call('add')->assertHasErrors('file');
    $page->set('kind', 'passport')->set('file', pdf())->call('add')->assertHasErrors('kind');
    $page->set('kind', 'declaration')->set('number', 'D-7')->set('file', pdf('declaration.pdf'))->call('add')->assertHasNoErrors();
    $theirs = $clearance->papers()->where('source', Source::Company)->sole();
    expect($theirs->kind)->toBe(CustomsPaperKind::Declaration)->and($theirs->number)->toBe('D-7');
    $this->get(route('account.customs-paper', [$broker, $clearance->id, "declaration-{$theirs->id}"]))->assertOk()->assertHeader('content-type', 'application/pdf');

    foreach ([$ours, $shared] as $paper) {
        expect(fn () => app(RemovePaper::class)($clearance, $paper->id, new Origin(User::factory()->create(), Source::Company)))->toThrow(ModelNotFoundException::class);
    }
    $page->call('remove', $theirs->id);
    expect(CustomsPaper::query()->orderBy('id')->pluck('id')->all())->toBe([$ours->id, $shared->id]);
});

it('packs everything into one file, with zeros and formulas kept as text', function () {
    $broker = broker();
    $trip = borderTrip(ShipmentStatus::AtLoading);
    giveCertificate($trip, ['number' => 'B-9', 'seals' => ['00123']]);
    driverPhoto($trip->driver, DriverDocument::Passport);
    $clearance = customsFile($trip, $broker);
    app(AddPaper::class)($clearance, CustomsPaperKind::Invoice, pdf(), $this->office, '=1+1');
    asPartner($broker);

    $open = function (string $url): array {
        $response = $this->get($url)->assertOk();
        $path = tempnam(sys_get_temp_dir(), 'zip');
        file_put_contents($path, $response->streamedContent());
        $zip = new ZipArchive;
        $zip->open($path);
        $names = array_map(fn (int $i): string => (string) $zip->getNameIndex($i), range(0, $zip->numFiles - 1));
        $sheet = $path.'.xlsx';
        file_put_contents($sheet, $zip->getFromName('00-declaration.xlsx'));
        $reader = new Reader;
        $reader->open($sheet);
        $rows = [];
        foreach ($reader->getSheetIterator() as $page) {
            foreach ($page->getRowIterator() as $row) {
                $rows[] = array_map(strval(...), $row->toArray());
            }
        }

        return [$names, collect($rows)];
    };

    [$names, $rows] = $open(route('account.customs-pack', [$broker, $clearance->id]));
    expect($names)->toBe(['00-declaration.xlsx', '01-invoice.pdf', '02-passport.jpg'])
        ->and($rows->firstWhere(0, 'السيلات')[1])->toBe('00123')
        ->and($rows->firstWhere(0, 'الفاتورة التجارية')[1])->toBe('=1+1 · موجودة')
        ->and($rows->firstWhere(0, 'البوجر')[1])->toBe('B-9 · مسجّل عندنا')
        ->and($rows->pluck(0))->toContain('رقم الجواز')
        ->and(Activity::query()->where('log_name', 'customs')->where('event', 'downloaded')->count())->toBe(1);

    app(MoveClearance::class)->clear($clearance, $this->office, 'D-1');
    [$names, $rows] = $open(route('account.customs-pack', [$broker, $clearance->id]));
    expect($names)->toBe(['00-declaration.xlsx', '01-invoice.pdf'])->and($rows->pluck(0))->not->toContain('رقم الجواز');
});

// The driver.

it('shows the driver where the customs papers stand, until the truck is across', function () {
    $broker = broker(['contact_phone_e164' => '+9647700000077']);
    $trip = borderTrip(ShipmentStatus::AtLoading);
    $clearance = customsFile($trip, $broker);
    $this->actingAs($trip->driver->user);
    $customs = fn (): ?array => $this->getJson('/api/v1/me/trip')->assertOk()->json('data.customs');

    expect($customs())->toBeNull();
    giveCertificate($trip);
    expect($customs())->toBeNull();
    app(MoveShipment::class)($trip->refresh(), ShipmentStatus::AtBorder, $this->office);
    expect($customs())->toMatchArray(['state' => 'working', 'contact' => 'مكتب التخليص التجريبي', 'phone' => '+964 770 000 0077']);
    app(MoveClearance::class)->submit($clearance, $this->office, 'D-1');
    app(MoveClearance::class)->ask($clearance, $this->office, 'سؤال داخلي');
    expect($customs()['state'])->toBe('working')->and(json_encode($customs(), JSON_UNESCAPED_UNICODE))->not->toContain('سؤال داخلي');
    app(MoveClearance::class)->clear($clearance, $this->office);
    expect($customs())->toMatchArray(['state' => 'cleared', 'number' => 'D-1']);
    app(MoveShipment::class)($trip->refresh(), ShipmentStatus::InTransit, $this->office);
    expect($customs())->toBeNull();
});

it('tells in the privacy text who sees the driver\'s papers at the border', function () {
    $body = Page::query()->where('slug', 'privacy')->firstOrFail()->blocks->pluck('data.body');

    expect($body->pluck('ar')->implode(' '))->toContain('المخلّص الكمركي')->and($body->pluck('en')->implode(' '))->toContain('customs broker');
});
