<?php

use App\Certificates\Sheet\Columns;
use App\Enums\CertificateBasis;
use App\Enums\CertificateStatus;
use App\Enums\DriverStatus;
use App\Enums\ShipmentPaperKind;
use App\Enums\ShipmentStatus;
use App\Enums\SiteType;
use App\Enums\Source;
use App\Filament\Pages\ManageLogisticsSettings;
use App\Filament\Resources\LoadingCertificates\LoadingCertificateResource;
use App\Filament\Resources\LoadingCertificates\Pages\ListLoadingCertificates;
use App\Filament\Resources\Products\Pages\EditProduct;
use App\Filament\Resources\SheetImports\Pages\ViewSheetImport;
use App\Filament\Resources\SheetImports\SheetImportResource;
use App\Filament\Resources\Shipments\Pages\ListShipments;
use App\Filament\Resources\Shipments\Pages\ViewShipment;
use App\Filament\Resources\Shipments\ShipmentResource;
use App\Models\Driver;
use App\Models\LoadingCertificate;
use App\Models\SheetImport;
use App\Models\Shipment;
use App\Models\ShipmentPaper;
use App\Models\Site;
use App\Models\User;
use App\Settings\LogisticsSettings;
use App\Shipments\Papers\SendPaper;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\Support\Spreadsheet;

beforeEach(function (): void {
    Filament::setCurrentPanel(Filament::getPanel('admin'));
    Storage::fake(ShipmentPaper::DISK);
    $this->travelTo('2027-03-10 09:00:00');
    $this->reader = fakePaperReader();
});

function certificateAdmin(): User
{
    $user = staff('admin');
    $user->forceFill(['app_authentication_secret' => 'JBSWY3DPEHPK3PXP'])->save();
    test()->actingAs($user);

    return $user;
}

function tripAtSite(?Site $site = null, ShipmentStatus $status = ShipmentStatus::AtLoading): Shipment
{
    $driver = Driver::factory()->complete(DriverStatus::Approved)->create(['reading_consent_at' => now()]);

    return Shipment::factory()->driven($status, $driver)->create(array_filter(['loading_site_id' => $site?->id]));
}

function photographed(Shipment $trip): ShipmentPaper
{
    return app(SendPaper::class)($trip->load('driver.user'), ShipmentPaperKind::Certificate, UploadedFile::fake()->image('b.jpg', 900, 1200), asDriver($trip->driver));
}

/** A button of the certificate's section on the shipment page. */
function onCertificate(string $action): TestAction
{
    return TestAction::make("certificate_{$action}")->schemaComponent('certificate-section', 'infolist');
}

/** An uploaded Excel file, as the browser sends it. Livewire tidies away uploads that look a day old, so call this at the real time. */
function excelFile(array $rows, string $name = 'بوجر.xlsx'): UploadedFile
{
    $path = Storage::disk(SheetImport::DISK)->path(Spreadsheet::store($rows, 'made/for-the-test.xlsx'));

    return UploadedFile::fake()->createWithContent($name, file_get_contents($path));
}

it('shows certificates and files to staff, and the photo only to them', function () {
    $trip = tripAtSite();
    $photo = route('filament.admin.shipment-paper', photographed($trip));
    $sheet = SheetImport::query()->create(['loading_site_id' => $trip->loading_site_id, 'file_name' => 'x.xlsx', 'path' => 'sheets/x.xlsx', 'source' => Source::Excel, 'created_by' => certificateAdmin()->id, 'rows' => []]);
    $pages = [LoadingCertificateResource::getUrl(), SheetImportResource::getUrl(), SheetImportResource::getUrl('view', ['record' => $sheet]), ShipmentResource::getUrl('view', ['record' => $trip])];

    foreach (['admin' => null, 'sales' => staff('sales')] as $user) {
        $user && $this->actingAs($user);
        foreach ($pages as $url) {
            $this->get($url)->assertOk();
        }
        expect($this->get($photo)->assertOk()->headers->get('Cache-Control'))->toContain('no-store');
    }

    $this->actingAs(staff('editor'))->get($pages[0])->assertForbidden();
    $this->get($photo)->assertForbidden();
    $this->actingAs($trip->driver->user)->get($photo)->assertForbidden();
    auth()->logout();
    expect($this->get($photo)->status())->not->toBe(200);
});

it('puts what waits for a person first, and counts it in the menu', function () {
    certificateAdmin();
    $odd = giveCertificate(tripAtSite(), ['number' => 'B-1', 'netKg' => 20000]);
    $right = giveCertificate(tripAtSite(), ['number' => 'B-2']);

    Livewire::test(ListLoadingCertificates::class)->assertCanSeeTableRecords([$odd, $right], inOrder: true)
        ->assertSee(__('certificates.problem.weight_far'))
        ->searchTable('B-2')->assertCanSeeTableRecords([$right])->assertCanNotSeeTableRecords([$odd]);
    expect(LoadingCertificateResource::getNavigationBadge())->toBe('1');

    $waiting = tripAtSite();
    Livewire::test(ListShipments::class)->filterTable('no_certificate')->assertCanSeeTableRecords([$waiting, $odd->shipment])->assertCanNotSeeTableRecords([$right->shipment]);
});

it('lets staff check the photo, correct a value and send the truck on', function () {
    $admin = certificateAdmin();
    $trip = tripAtSite();
    $this->reader->change = ['certificate_no' => 'P-7?01'];
    $this->reader->problems = ['certificate_no' => 'unreadable'];
    photographed($trip);

    Livewire::test(ViewShipment::class, ['record' => $trip->tracking_no])
        ->assertActionVisible(onCertificate('enter'))->assertActionVisible(onCertificate('confirm'))->assertActionVisible(onCertificate('photo'))
        ->mountAction(onCertificate('enter'))
        ->assertActionDataSet(fn (array $data): array => ['certificate_no' => 'P-7?01', 'volume_l' => 33000])
        ->setActionData(['certificate_no' => 'P-7001', 'seals' => ['5001', '5002 5003', '5004'], 'left_at' => null])
        ->callMountedAction()->assertHasNoActionErrors()->assertNotified(__('certificates.actions.saved_confirmed'))
        ->assertActionDoesNotExist(onCertificate('enter'))->assertActionDoesNotExist(onCertificate('confirm'))->assertActionDoesNotExist(onCertificate('photo'))->assertActionVisible(onCertificate('void'));

    expect($trip->refresh()->status)->toBe(ShipmentStatus::Loaded)
        ->and($trip->certificate()->sole()->only('certificate_no', 'net_kg', 'seals', 'basis', 'confirmed_by'))
        ->toBe(['certificate_no' => 'P-7001', 'net_kg' => 34000, 'seals' => ['5001', '5002', '5003', '5004'], 'basis' => CertificateBasis::Staff, 'confirmed_by' => $admin->id]);
});

it('checks what staff type', function () {
    certificateAdmin();
    $trip = tripAtSite();
    Livewire::test(ViewShipment::class, ['record' => $trip->tracking_no])
        ->callAction(onCertificate('enter'), ['certificate_no' => '', 'issued_on' => '2027-03-12', 'net_kg' => '', 'volume_l' => 'abc'])
        ->assertHasActionErrors(['certificate_no', 'issued_on', 'net_kg', 'volume_l']);
    expect(LoadingCertificate::count())->toBe(0);

    // Odd but possible: it is kept and waits, and a second person or a second look accepts it.
    Livewire::test(ViewShipment::class, ['record' => $trip->tracking_no])
        ->callAction(onCertificate('enter'), ['certificate_no' => 'B-5', 'issued_on' => '2027-03-10', 'net_kg' => '20', 'volume_l' => '000', 'seals' => []])
        ->assertHasNoActionErrors()->assertNotified(__('certificates.actions.saved_review'))
        ->callAction(onCertificate('confirm'))->assertNotified(__('certificates.actions.saved_confirmed'));
    expect($trip->refresh()->status)->toBe(ShipmentStatus::Loaded);
});

it('takes a time of leaving up to now, in Baghdad time', function () {
    certificateAdmin();
    $enter = fn (Shipment $trip, string $leftAt) => Livewire::test(ViewShipment::class, ['record' => $trip->tracking_no])
        ->callAction(onCertificate('enter'), ['certificate_no' => "B-{$trip->id}", 'issued_on' => '2027-03-10', 'net_kg' => '34', 'seals' => [], 'left_at' => $leftAt]);

    // It is 12:00 in Baghdad.
    $enter($trip = tripAtSite(), '2027-03-10 11:40')->assertHasNoActionErrors();
    $enter(tripAtSite(), '2027-03-10 12:10')->assertHasActionErrors(['left_at']);
    expect($trip->certificate()->sole()->left_at->format('Y-m-d H:i'))->toBe('2027-03-10 08:40')->and($trip->refresh()->status)->toBe(ShipmentStatus::Departed);
});

it('takes a certificate back with a reason, and a photo from staff', function () {
    $this->travelBack();
    certificateAdmin();
    $trip = tripAtSite();
    giveCertificate($trip);

    Livewire::test(ViewShipment::class, ['record' => $trip->tracking_no])
        ->callAction(onCertificate('void'), ['reason' => ''])->assertHasActionErrors(['reason'])
        ->callAction(onCertificate('void'), ['reason' => 'كُتب لشحنة أخرى'])->assertHasNoActionErrors()
        ->callAction(onCertificate('photo'), ['file' => [UploadedFile::fake()->image('b.jpg', 900, 1200)]])->assertHasNoActionErrors();

    expect($trip->certificate()->sole())->certificate_no->toBe('P-7001')->status->toBe(CertificateStatus::NeedsReview)
        ->and(LoadingCertificate::query()->where('status', CertificateStatus::Void)->sole()->void_reason)->toBe('كُتب لشحنة أخرى')
        ->and($trip->refresh()->status)->toBe(ShipmentStatus::Loaded);
});

it('gives sales no buttons', function () {
    $trip = tripAtSite();
    giveCertificate($trip, ['netKg' => 20000]);
    $this->actingAs(staff('sales'));

    Livewire::test(ViewShipment::class, ['record' => $trip->tracking_no])
        ->assertActionDoesNotExist(onCertificate('enter'))->assertActionDoesNotExist(onCertificate('confirm'))->assertActionDoesNotExist(onCertificate('photo'))->assertActionDoesNotExist(onCertificate('void'));
    Livewire::test(ListLoadingCertificates::class)->assertActionVisible('download')->assertActionHidden('upload');
});

it('sends a sheet to a manufacturer and takes it back', function () {
    $this->travelBack();
    certificateAdmin();
    $site = Site::factory()->create(['type' => SiteType::Manufacturer]);
    $trip = tripAtSite($site);
    $list = Livewire::test(ListLoadingCertificates::class);
    $list->callAction('download', ['loading_site_id' => $site->id])->assertFileDownloaded();

    $row = array_fill(0, count(Columns::headings()), '');
    [$row[1], $row[2], $row[7], $row[15]] = ['B-1', now()->toDateString(), 34, $trip->tracking_no];
    $list->callAction('upload', ['loading_site_id' => $site->id, 'path' => [excelFile([Columns::headings(), $row, ['', 'B-2', '', '', '999', '', '', '34']])]])->assertHasNoActionErrors();
    $sheet = SheetImport::query()->sole();

    expect($sheet->only('confirmed', 'refused', 'file_name', 'source'))->toBe(['confirmed' => 1, 'refused' => 1, 'file_name' => 'بوجر.xlsx', 'source' => Source::Excel])
        ->and($trip->refresh()->status)->toBe(ShipmentStatus::Loaded)->and($trip->events()->sole()->source)->toBe(Source::Excel);
    $list->assertRedirect(SheetImportResource::getUrl('view', ['record' => $sheet]));
    $this->get(SheetImportResource::getUrl('view', ['record' => $sheet]))->assertSee($trip->tracking_no)->assertSee(__('certificates.sheet.why.unknown_plate'));
    Livewire::test(ViewSheetImport::class, ['record' => $sheet->id])->callAction('original')->assertFileDownloaded('بوجر.xlsx');
});

it('says why a file is of no use and does not keep it', function () {
    $this->travelBack();
    certificateAdmin();
    $site = Site::factory()->create(['type' => SiteType::Manufacturer]);
    Livewire::test(ListLoadingCertificates::class)
        ->callAction('download', ['loading_site_id' => $site->id])->assertNotified(__('certificates.sheet.errors.empty'));
    Livewire::test(ListLoadingCertificates::class)
        ->callAction('upload', ['loading_site_id' => $site->id, 'path' => [excelFile([['الاسم', 'العمر']])]])->assertNotified(__('certificates.sheet.errors.columns'));

    expect(SheetImport::count())->toBe(0)->and(Storage::disk(SheetImport::DISK)->files('sheets'))->toBe([]);
});

it('touches no other private file when someone tampers with the upload', function () {
    certificateAdmin();
    $site = Site::factory()->create(['type' => SiteType::Manufacturer]);
    Storage::disk(SheetImport::DISK)->put('papers/secret.jpg', 'x');

    Livewire::test(ListLoadingCertificates::class)->mountAction('upload')
        ->set('mountedActions.0.data', ['loading_site_id' => $site->id, 'path' => ['a' => 'papers/secret.jpg'], 'file_name' => ['a' => 'x.xlsx']])
        ->callMountedAction();

    expect(Storage::disk(SheetImport::DISK)->exists('papers/secret.jpg'))->toBeTrue()->and(SheetImport::count())->toBe(0);
});

it('tells the office when a certificate waits for a person', function () {
    $admin = certificateAdmin();
    $trip = tripAtSite();
    giveCertificate($trip, ['netKg' => 20000]);

    expect($admin->notifications()->sole()->data['title'])->toContain($trip->tracking_no);
    giveCertificate(tripAtSite(), ['number' => 'B-2']);
    expect($admin->notifications()->count())->toBe(1);
});

it('lets the owner set how far the weight may be off, and the density of a product', function () {
    $user = staff('owner');
    $user->forceFill(['app_authentication_secret' => 'JBSWY3DPEHPK3PXP'])->save();
    $this->actingAs($user);
    Livewire::test(ManageLogisticsSettings::class)->fillForm(['weight_far_percent' => 0])->call('save')->assertHasFormErrors(['weight_far_percent'])
        ->fillForm(['weight_far_percent' => 50])->call('save')->assertHasNoFormErrors();
    expect(app(LogisticsSettings::class)->refresh()->weight_far_percent)->toBe(50);

    $trip = tripAtSite();
    $trip->product->update(['packing_options' => []]);
    expect(giveCertificate($trip, ['netKg' => 20000])->isConfirmed())->toBeTrue();

    Livewire::test(EditProduct::class, ['record' => $trip->product->getRouteKey()])
        ->fillForm(['density_min' => 1.2, 'density_max' => 1.0])->call('save')->assertHasFormErrors(['density_max'])
        ->fillForm(['density_min' => 0.95, 'density_max' => 1.06])->call('save')->assertHasNoFormErrors();
    expect($trip->product->refresh()->only('density_min', 'density_max'))->toEqual(['density_min' => 0.95, 'density_max' => 1.06]);
});
