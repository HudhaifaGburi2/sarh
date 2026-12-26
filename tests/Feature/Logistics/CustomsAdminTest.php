<?php

/* Customs clearance in the admin (ADR 0018). Every name and number here is invented. */

use App\Customs\AddPaper;
use App\Customs\BrokerDesk;
use App\Customs\MoveClearance;
use App\Customs\OpenClearance;
use App\Enums\ClearanceStatus;
use App\Enums\CustomsDirection;
use App\Enums\CustomsPaperKind;
use App\Enums\DriverDocument;
use App\Enums\Refusal;
use App\Enums\ShipmentStatus;
use App\Enums\SiteType;
use App\Filament\Pages\ManageCustomsSettings;
use App\Filament\Resources\CustomsClearances\CustomsClearanceResource;
use App\Filament\Resources\CustomsClearances\Pages\ListCustomsClearances;
use App\Filament\Resources\CustomsClearances\Pages\ViewCustomsClearance;
use App\Filament\Resources\CustomsClearances\Widgets\CustomsStats;
use App\Filament\Resources\Loads\Pages\CreateLoad;
use App\Filament\Resources\Loads\Pages\EditLoad;
use App\Filament\Resources\Organizations\Pages\ManageOrganizations;
use App\Filament\Resources\Products\Pages\EditProduct;
use App\Filament\Resources\Shipments\Pages\ViewShipment;
use App\Models\CustomsClearance;
use App\Models\CustomsPaper;
use App\Models\Load;
use App\Models\Order;
use App\Models\Organization;
use App\Models\Shipment;
use App\Models\Site;
use App\Models\User;
use App\Settings\CustomsSettings;
use App\Shipments\CancelShipment;
use App\Shipments\MoveShipment;
use App\Support\Origin;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;

beforeEach(function (): void {
    Filament::setCurrentPanel(Filament::getPanel('admin'));
    Storage::fake('local');
    $this->office = staff('admin');
    $this->office->forceFill(['app_authentication_secret' => 'JBSWY3DPEHPK3PXP'])->save();
    $this->actingAs($this->office);
    $this->by = Origin::staff($this->office);
});

/** A button of the papers' section. */
function onPapers(string $action): TestAction
{
    return TestAction::make($action)->schemaComponent('papers-section', 'infolist');
}

it('opens for staff who see trips, and shows the driver\'s papers only to those who may see them', function () {
    $clearance = customsFile();
    driverPhoto($clearance->shipment->driver, DriverDocument::Passport);
    $clearance->shipment->driver->privateDetails->update(['passport_no' => 'T0000001']);
    $paper = app(AddPaper::class)($clearance, CustomsPaperKind::Invoice, pdf(), $this->by);
    [$list, $view] = [CustomsClearanceResource::getUrl(), CustomsClearanceResource::getUrl('view', ['record' => $clearance])];
    [$file, $pack] = [route('filament.admin.customs-paper', $paper), route('filament.admin.customs-pack', $clearance)];
    $passport = route('filament.admin.driver-document', [$clearance->shipment->driver, 'passport']);

    foreach ([$list, $file, $pack] as $url) {
        $this->get($url)->assertOk();
    }
    $this->get($view)->assertOk()->assertSee('T0000001')->assertSee($passport, false);

    $this->actingAs(staff('sales'));
    $this->get($list)->assertOk();
    $this->get($view)->assertOk()->assertDontSee('T0000001')->assertDontSee($passport, false);
    $this->get($pack)->assertOk();
    Livewire::test(ViewCustomsClearance::class, ['record' => $clearance->id])->assertActionVisible(onPapers('download'))->assertDontSee(__('customs.actions.add'))->assertActionHidden('submit');
    expect(Activity::query()->where('log_name', 'customs')->pluck('properties')->pluck('driver_papers')->all())->toEqualCanonicalizing([true, false]);

    $this->actingAs(staff('editor'));
    foreach ([$list, $view, $file, $pack, ManageCustomsSettings::getUrl()] as $url) {
        $this->get($url)->assertForbidden();
    }
    $this->actingAs($clearance->shipment->driver->user);
    foreach ([$file, $pack] as $url) {
        $this->get($url)->assertForbidden();
    }
});

it('opens a file from the shipment, and asks only for a border of the right kind', function () {
    $trip = Shipment::factory()->driven(ShipmentStatus::Loaded)->create();
    $border = Site::factory()->create(['type' => SiteType::Border]);
    $open = TestAction::make('customs_open')->schemaComponent('customs-section', 'infolist');

    Livewire::test(ViewShipment::class, ['record' => $trip->tracking_no])->assertOk()->callAction($open, ['border' => $border->id, 'direction' => 'export'])->assertHasNoFormErrors()->assertRedirect();
    $clearance = $trip->clearances()->sole();
    expect($trip->refresh()->border_site_id)->toBe($border->id)->and($clearance->usual_usd)->toBeNull();
    $this->get(CustomsClearanceResource::getUrl('view', ['record' => $clearance]))->assertOk()->assertSee($trip->tracking_no)->assertSee(__('customs.hints.no_usual'));

    // A truck inside the country has no customs.
    $home = Shipment::factory()->driven()->create(['destination_site_id' => Site::factory()->create()->id]);
    Livewire::test(ViewShipment::class, ['record' => $home->tracking_no])->assertDontSee(__('customs.hints.none'));
});

it('takes a file through its steps', function () {
    $trip = borderTrip(ShipmentStatus::AtLoading);
    giveCertificate($trip);
    app(MoveShipment::class)($trip->refresh(), ShipmentStatus::AtBorder, $this->by);
    $clearance = customsFile($trip);
    $page = Livewire::test(ViewCustomsClearance::class, ['record' => $clearance->id])->assertOk()->assertActionHidden('ask')->assertActionHidden('reject');

    $page->callAction('submit', [])->assertHasFormErrors(['declaration_no'])->fillForm(['declaration_no' => 'D-1'])->callMountedAction()->assertHasNoFormErrors();
    expect($clearance->refresh()->status)->toBe(ClearanceStatus::Submitted);
    $page->assertActionHidden('submit')->callAction('ask', ['question' => 'الفاتورة بدون ختم'])->assertSee('الفاتورة بدون ختم');
    $page->assertActionHasLabel('submit', __('customs.actions.answered'))->callAction('submit', ['declaration_no' => 'D-1']);
    $page->callAction('reject', ['reason' => 'خطأ في الوزن']);
    expect($clearance->refresh()->status)->toBe(ClearanceStatus::Rejected);
    $page->callAction('clear', ['declaration_no' => 'D-2', 'fee_usd' => 150])->assertHasNoFormErrors();
    expect($clearance->refresh()->status)->toBe(ClearanceStatus::Cleared)->and($clearance->declaration_no)->toBe('D-2')->and($clearance->fee_usd)->toBe('150.00')
        ->and($trip->refresh()->status)->toBe(ShipmentStatus::CustomsCleared);

    // Pressed by mistake: it can be taken back.
    $page->assertActionHasLabel('submit', __('customs.actions.take_back'))->callAction('submit', ['declaration_no' => 'D-2']);
    expect($clearance->refresh()->status)->toBe(ClearanceStatus::Submitted)->and($clearance->cleared_at)->toBeNull();
});

it('adds papers for a truck and for its order, and deletes a wrong one', function () {
    $order = Order::factory()->create();
    $clearance = customsFile(borderTrip(ShipmentStatus::Loaded, ['order_id' => $order->id]));
    $page = Livewire::test(ViewCustomsClearance::class, ['record' => $clearance->id])->assertSee('data-pack="0 / 9"', false);

    $page->callAction(onPapers('add'), ['kind' => 'invoice', 'file' => pdf(), 'number' => 'INV-1'])->assertHasNoFormErrors()->assertSee('data-pack="1 / 9"', false);
    $page->callAction(onPapers('add'), ['kind' => 'origin', 'file' => pdf(), 'for_order' => true])->assertHasNoFormErrors()->assertSee('data-pack="2 / 9"', false);
    $page->callAction(onPapers('add'), ['kind' => 'invoice'])->assertHasFormErrors(['file']);
    [$invoice, $origin] = [CustomsPaper::query()->firstWhere('kind', 'invoice'), CustomsPaper::query()->firstWhere('kind', 'origin')];
    expect($invoice->customs_clearance_id)->toBe($clearance->id)->and($invoice->number)->toBe('INV-1')->and($invoice->created_by)->toBe($this->office->id)
        ->and($origin->order_id)->toBe($order->id)->and($origin->customs_clearance_id)->toBeNull();

    $page = Livewire::test(ViewCustomsClearance::class, ['record' => $clearance->id]);
    $page->callAction(TestAction::make('remove')->arguments(['paper' => $origin->id]))->assertSee('data-pack="1 / 9"', false);
    expect(CustomsPaper::query()->pluck('id')->all())->toBe([$invoice->id]);

    // A paper of another truck cannot be named.
    $other = app(AddPaper::class)(customsFile(borderTrip()), CustomsPaperKind::Invoice, pdf(), $this->by);
    $page->callAction(TestAction::make('remove')->arguments(['paper' => $other->id]))->assertNotFound();
    expect($other->fresh())->not->toBeNull();
});

it('says no to a file that is not what it says', function () {
    $clearance = customsFile();
    $fake = UploadedFile::fake()->createWithContent('page.pdf', '<html></html>');

    Livewire::test(ViewCustomsClearance::class, ['record' => $clearance->id])->callAction(onPapers('add'), ['kind' => 'invoice', 'file' => $fake]);
    expect(CustomsPaper::query()->count())->toBe(0);
});

it('gives a file to a broker, writes to them and asks the driver', function () {
    $broker = broker(['contact_phone_e164' => '+9647700000077']);
    broker(['name' => 'مكتب آخر']);
    $clearance = customsFile();
    $page = Livewire::test(ViewCustomsClearance::class, ['record' => $clearance->id])->assertActionHidden('tell_broker');

    $page->callAction('details', ['broker_id' => $broker->id, 'fee_usd' => 120.5, 'usual_usd' => 350, 'declaration_no' => ''])->assertHasNoFormErrors();
    expect($clearance->refresh()->broker_id)->toBe($broker->id)->and($clearance->fee_usd)->toBe('120.50')->and($clearance->declaration_no)->toBeNull();

    $url = Livewire::test(ViewCustomsClearance::class, ['record' => $clearance->id])->assertActionVisible('tell_broker')->instance()->getAction('tell_broker')->getUrl();
    expect($url)->toContain('9647700000077')->and(urldecode($url))->toContain("/ar/account/{$broker->code}/clearances/{$clearance->public_id}", $clearance->shipment->tracking_no);

    Livewire::test(ViewCustomsClearance::class, ['record' => $clearance->id])->callAction('ask_driver')->assertNotified(__('customs.actions.asked'));
    expect($clearance->shipment->driver->user->notifications()->get()->pluck('data.kind'))->toContain('customs_papers');
});

it('says what the saving still waits for', function () {
    Livewire::test(CustomsStats::class)->assertSee(__('customs.stats.no_saving'));
    customsSettings(['usual_usd' => '350.00']);
    Livewire::test(CustomsStats::class)->assertSee(__('customs.stats.saving_later'))->assertDontSee(__('customs.stats.no_saving'));
});

it('lists files by what they wait for, with what they cost and save', function () {
    customsSettings(['usual_usd' => '350.00']);
    $move = app(MoveClearance::class);
    $collecting = customsFile();
    $asked = customsFile();
    $move->ask($move->submit($asked, $this->by, 'D-1'), $this->by, 'سؤال');
    $cleared = $move->clear(customsFile(), $this->by, 'D-2', '150.00');

    Livewire::test(ListCustomsClearances::class)->assertCanSeeTableRecords([$collecting])->assertCanNotSeeTableRecords([$asked, $cleared])
        ->set('activeTab', 'answer')->assertCanSeeTableRecords([$asked])->assertCanNotSeeTableRecords([$collecting])
        ->set('activeTab', 'all')->assertCanSeeTableRecords([$collecting, $asked, $cleared])->searchTable('D-2')->assertCanSeeTableRecords([$cleared])->assertCanNotSeeTableRecords([$asked])->assertSee('200 USD');
    expect(CustomsClearanceResource::getNavigationBadge())->toBe('1');
    Livewire::test(CustomsStats::class)->assertSee('200 USD')->assertSee('150 USD');

    // Dearer than before: the minus stays before the number in Arabic.
    $move->clear($asked, $this->by, 'D-1', '600.00');
    Livewire::test(CustomsStats::class)->assertSee("\u{200E}-50 USD");
});

it('keeps the settings, and takes them for new files only', function () {
    $broker = broker();
    $old = customsFile();
    Livewire::test(ManageCustomsSettings::class)->assertOk()->fillForm(['papers' => ['invoice', 'contract'], 'usual_usd' => 350, 'broker_id' => $broker->id])->call('save')->assertHasNoFormErrors();

    expect(app(CustomsSettings::class)->refresh()->papers)->toBe(['invoice', 'contract'])->and(app(CustomsSettings::class)->usual_usd)->toBe('350.00');
    $new = customsFile();
    expect($new->broker_id)->toBe($broker->id)->and($new->usual_usd)->toBe('350.00')->and($old->refresh()->broker_id)->toBeNull();

    Livewire::test(ManageCustomsSettings::class)->fillForm(['usual_usd' => null, 'broker_id' => null])->call('save')->assertHasNoFormErrors();
    expect(app(CustomsSettings::class)->refresh()->usual_usd)->toBeNull();
});

it('has the border on a load, the tariff code on a product and the licence on a broker', function () {
    $border = borderTrip()->border;
    $product = demoCatalogue();
    $home = Site::factory()->create();
    $abroad = Site::factory()->create(['country_iso3' => 'JOR', 'type' => SiteType::Customer]);
    Livewire::test(CreateLoad::class)->fillForm([
        'product_id' => $product->id, 'loading_site_id' => $home->id, 'destination_site_id' => $abroad->id, 'border_site_id' => $border->id,
        'trucks_needed' => 2, 'planned_kg_per_truck' => 34, 'loading_from' => now()->addDay()->toDateString(), 'loading_to' => now()->addDays(2)->toDateString(),
    ])->call('create')->assertHasNoFormErrors();
    expect(Load::query()->latest('id')->first()->border_site_id)->toBe($border->id);

    Livewire::test(EditProduct::class, ['record' => $product->getRouteKey()])->fillForm(['hs_code' => 'abc'])->call('save')->assertHasFormErrors(['hs_code'])
        ->fillForm(['hs_code' => '2713.20'])->call('save')->assertHasNoFormErrors();
    expect($product->refresh()->hs_code)->toBe('2713.20');

    Livewire::test(ManageOrganizations::class)->mountAction('create')->fillForm(['type' => 'broker', 'name' => 'مخلّص جديد', 'country_iso3' => 'IRQ', 'status' => 'approved'])
        ->fillForm(['licence_no' => 'L-55'])->callMountedAction()->assertHasNoFormErrors();
    expect(Organization::query()->firstWhere('licence_no', 'L-55')->name)->toBe('مخلّص جديد');
});

it('rings the office for a truck at the border whose file is not ready, once customs matter', function () {
    $bells = fn (): string => $this->office->notifications()->get()->pluck('data.title')->implode(' | ');
    $ready = borderTrip(ShipmentStatus::AtLoading);
    giveCertificate($ready);
    app(MoveClearance::class)->submit(customsFile($ready), Origin::staff(User::factory()->create()), 'D-1');
    app(MoveShipment::class)($ready->refresh(), ShipmentStatus::AtBorder, $this->by);
    expect($bells())->not->toContain($ready->tracking_no);

    $late = borderTrip(ShipmentStatus::AtLoading);
    giveCertificate($late);
    customsFile($late);
    app(MoveShipment::class)($late->refresh(), ShipmentStatus::AtBorder, $this->by);
    expect($bells())->toContain(__('customs.notify.at_border', ['tracking' => $late->tracking_no], 'ar'))
        ->and(CustomsClearance::query()->open()->count())->toBe(2);
});

it('rings the office for each file of a truck that has two at the border', function () {
    $trip = borderTrip(ShipmentStatus::AtLoading);
    giveCertificate($trip);
    customsFile($trip);
    app(OpenClearance::class)($trip, $trip->border, $this->by, CustomsDirection::Transit);
    app(MoveShipment::class)($trip->refresh(), ShipmentStatus::AtBorder, $this->by);

    expect($trip->refresh()->status)->toBe(ShipmentStatus::AtBorder)
        ->and($this->office->notifications()->get()->where('data.title', __('customs.notify.at_border', ['tracking' => $trip->tracking_no], 'ar')))->toHaveCount(2);
});

it('rings the office to withdraw a declaration that was cleared already when the trip is cancelled', function () {
    $trip = borderTrip();
    $clearance = app(MoveClearance::class)->clear(customsFile($trip), $this->by, 'D-77', '150.00');
    app(CancelShipment::class)($trip, $this->by, 'تأجلت الطلبية');

    $news = $this->office->notifications()->get()->firstWhere('data.title', __('customs.notify.withdraw', ['tracking' => $trip->tracking_no], 'ar'));
    expect($news?->data['body'])->toContain('D-77')->and($clearance->refresh()->status)->toBe(ClearanceStatus::Cleared);
});

it('cancels a file at a wrong crossing, and opens it again', function () {
    $broker = broker();
    $trip = borderTrip();
    $wrong = app(MoveClearance::class)->submit(customsFile($trip, $broker), $this->by, 'D-1');
    Livewire::test(ViewCustomsClearance::class, ['record' => $wrong->id])->callAction('cancel')->assertNotified(__('customs.actions.done'))->assertActionHidden('cancel')->assertActionHidden('submit');

    expect($wrong->refresh()->status)->toBe(ClearanceStatus::Cancelled)->and(BrokerDesk::find($broker, $wrong->id))->toBeNull()
        ->and($this->office->notifications()->count())->toBe(0);

    $open = TestAction::make('customs_open')->schemaComponent('customs-section', 'infolist');
    Livewire::test(ViewShipment::class, ['record' => $trip->tracking_no])->callAction($open, ['border' => $trip->border_site_id, 'direction' => 'export'])->assertHasNoFormErrors()->assertRedirect();
    expect($wrong->refresh()->status)->toBe(ClearanceStatus::Collecting)->and($wrong->declaration_no)->toBeNull()->and($wrong->submitted_at)->toBeNull()
        ->and($trip->clearances()->count())->toBe(1);

    // Not for a trip that was called off.
    app(CancelShipment::class)($trip, $this->by, 'تأجلت الطلبية');
    expect($wrong->refresh()->status)->toBe(ClearanceStatus::Cancelled)
        ->and(refusal(fn () => app(OpenClearance::class)($trip, $trip->border, $this->by)))->toBe(Refusal::WrongStep);
});

it('opens the files of trucks that were taken before the load got its border', function () {
    $border = borderTrip()->border;
    $load = Load::factory()->open(4)->create();
    $waiting = Shipment::factory()->driven(ShipmentStatus::AtLoading)->create(['load_id' => $load->id]);
    $across = Shipment::factory()->driven(ShipmentStatus::InTransit)->create(['load_id' => $load->id]);
    $own = borderTrip(with: ['load_id' => $load->id, 'border_site_id' => Site::factory()->create(['type' => SiteType::Border])->id]);
    Livewire::test(EditLoad::class, ['record' => $load->id])->fillForm(['border_site_id' => $border->id])->call('save')->assertHasNoFormErrors();

    expect($waiting->refresh()->border_site_id)->toBe($border->id)->and($waiting->clearances()->sole()->border_site_id)->toBe($border->id)
        ->and($across->clearances()->count())->toBe(0)->and($own->clearances()->count())->toBe(0);
});
