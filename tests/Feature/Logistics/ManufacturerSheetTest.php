<?php

use App\Certificates\CertificateFacts;
use App\Certificates\RecordCertificate;
use App\Certificates\Sheet\Columns;
use App\Certificates\Sheet\ImportSheet;
use App\Certificates\Sheet\SheetForSite;
use App\Certificates\Sheet\SheetNotRead;
use App\Certificates\VoidCertificate;
use App\Enums\CertificateBasis;
use App\Enums\DriverStatus;
use App\Enums\ShipmentStatus;
use App\Enums\Source;
use App\Models\Driver;
use App\Models\LoadingCertificate;
use App\Models\Organization;
use App\Models\SheetImport;
use App\Models\Shipment;
use App\Models\Site;
use App\Models\User;
use App\Shipments\MoveShipment;
use App\Support\Origin;
use Illuminate\Support\Facades\Storage;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\XLSX\Writer;
use Tests\Support\Spreadsheet;

function truckAt(Site $site, ShipmentStatus $status = ShipmentStatus::Assigned, string $name = 'سائق تجريبي أول المثال'): Shipment
{
    return Shipment::factory()->driven($status, Driver::factory()->complete(DriverStatus::Approved)->create(['full_name' => $name]))->create(['loading_site_id' => $site->id]);
}

/** @param list<list<mixed>> $rows */
function importRows(Site $site, array $rows): SheetImport
{
    return app(ImportSheet::class)($site, Spreadsheet::store($rows), 'بوجر.xlsx', new Origin(User::factory()->create(), Source::Excel));
}

/** @return list<string> "row result why,why" for each row */
function told(SheetImport $sheet): array
{
    return array_map(fn (array $row): string => trim("{$row['row']} {$row['result']} ".implode(',', $row['why'])), $sheet->rows);
}

function downloadedRows(Site $site): array
{
    ob_start();
    SheetForSite::download($site)->sendContent();

    return Spreadsheet::rows(ob_get_clean());
}

/** Our own headings, and a right row for the truck. */
function filledRow(Shipment $trip, array $change = []): array
{
    $row = ['certificate_no' => 'B-1', 'issued_on' => '10/03/2027', 'driver_name' => $trip->driver->full_name, 'plate' => $trip->vehicle->plate_number, 'weight' => 34810, 'tracking' => $trip->tracking_no, ...$change];
    $cells = array_fill(0, count(Columns::headings()), '');

    foreach (Columns::headings() as $i => $heading) {
        $key = Columns::named($heading);
        $cells[$i] = $key === 'seal' ? ($row['seals'][$i - array_search('seal', array_map(Columns::named(...), Columns::headings()), true)] ?? '') : ($row[$key ?? ''] ?? '');
    }

    return $cells;
}

beforeEach(function (): void {
    Storage::fake(SheetImport::DISK);
    $this->travelTo('2027-03-10 15:00:00');
    $this->site = Site::factory()->create();
});

it('gives the manufacturer a sheet with every truck that waits, in the order of their own', function () {
    $trip = truckAt($this->site);
    $trip->vehicle->update(['plate_number' => '54321', 'plate_letter' => 'ب']);
    $onTheRoad = truckAt($this->site, ShipmentStatus::AtBorder);
    giveCertificate(truckAt($this->site, ShipmentStatus::AtLoading));
    truckAt($this->site, ShipmentStatus::Cancelled);
    truckAt(Site::factory()->create());
    [$headings, $first, $second] = $rows = downloadedRows($this->site);

    expect($rows)->toHaveCount(3)
        ->and($headings)->toBe(['ت', 'رقم البوجر', 'تاريخ البوجر', 'اسم السائق', 'رقم السيارة', 'العائدية', 'وزن بالتر', 'وزن بالطن', 'نوع المنتوج', 'جهة المرسل اليها', 'رقم السيل 1', 'رقم السيل 2', 'رقم السيل 3', 'رقم السيل 4', 'وقت المغادرة', 'رقم الشحنة'])
        ->and($first[0])->toBe(1)->and($first[1])->toBe('')->and($first[3])->toBe($trip->driver->full_name)->and($first[4])->toBe('54321')
        ->and($first[5])->toEndWith('ب')->and($first[8])->toBe($trip->product->localized('name', 'ar')->text)->and($first[15])->toBe($trip->tracking_no)
        ->and($second[15])->toBe($onTheRoad->tracking_no);
});

it('never writes what people typed as a formula', function () {
    truckAt($this->site, name: '=HYPERLINK("http://example.test")');

    expect(downloadedRows($this->site)[1][3])->toBe('=HYPERLINK("http://example.test")');
});

it('says so when no truck waits', function () {
    SheetForSite::download($this->site);
})->throws(SheetNotRead::class);

it('takes our sheet back filled in, and the same file again changes nothing', function () {
    $trips = [truckAt($this->site), truckAt($this->site, ShipmentStatus::AtLoading)];
    $rows = downloadedRows($this->site);
    foreach ([1, 2] as $n) {
        [$rows[$n][1], $rows[$n][2], $rows[$n][6], $rows[$n][7], $rows[$n][10], $rows[$n][11], $rows[$n][14]] = ["B-{$n}", new DateTimeImmutable('2027-03-10'), 34000, 34810, 70010 + $n, "0070{$n}", '14:30'];
    }
    $sheet = importRows($this->site, $rows);

    expect(told($sheet))->toBe(['2 confirmed', '3 confirmed'])->and($sheet->only('confirmed', 'needs_review', 'refused', 'unchanged'))->toBe(['confirmed' => 2, 'needs_review' => 0, 'refused' => 0, 'unchanged' => 0])
        ->and($trips[0]->refresh()->status)->toBe(ShipmentStatus::Departed)
        ->and($trips[0]->events()->pluck('occurred_at')->unique()->map->format('H:i')->all())->toContain('11:30')
        ->and($trips[0]->certificate()->sole()->only('certificate_no', 'net_kg', 'volume_l', 'seals', 'basis', 'sheet_import_id'))
        ->toBe(['certificate_no' => 'B-1', 'net_kg' => 34810, 'volume_l' => 34000, 'seals' => ['70011', '00701'], 'basis' => CertificateBasis::Manufacturer, 'sheet_import_id' => $sheet->id]);

    $before = LoadingCertificate::query()->get()->toArray();
    expect(told(importRows($this->site, $rows)))->toBe(['2 unchanged', '3 unchanged'])->and(LoadingCertificate::query()->get()->toArray())->toBe($before);
});

it('reads a sheet of their own: other order and names, a title above, columns we do not know', function () {
    $trip = truckAt($this->site);
    $trip->vehicle->update(['plate_number' => '54321']);
    $sheet = importRows($this->site, [
        ['معمل تجريبي'], [],
        ['السائق', 'رقم السيارة ', 'الوزن بالطن', 'ملاحظات', 'التاريخ', 'رقم البوجر', 'رقم السيلات', '', '', 'وزن باللتر'],
        [$trip->driver->full_name, '٥٤٣٢١ أربيل', '34.81', 'حار', '٢٠٢٧/٣/١٠', 'ب 77', '11', 12, '13', 34000],
        [], ['', '', '', '', '', '', '', '', '', ''],
    ]);
    $certificate = $trip->certificate()->sole();

    expect(told($sheet))->toBe(['4 confirmed'])
        ->and($certificate->only('net_kg', 'volume_l', 'seals'))->toBe(['net_kg' => 34810, 'volume_l' => 34000, 'seals' => ['11', '12', '13']])
        ->and($certificate->issued_on->toDateString())->toBe('2027-03-10')->and($certificate->raw['ملاحظات'])->toBe('حار')
        ->and($trip->refresh()->status)->toBe(ShipmentStatus::Loaded);
});

it('reads dates and times however Excel kept them', function (mixed $date, mixed $left, string $at) {
    $trip = truckAt($this->site);
    importRows($this->site, [Columns::headings(), filledRow($trip, ['issued_on' => $date, 'left_at' => $left])]);

    expect($trip->certificate()->sole()->issued_on->toDateString())->toBe('2027-03-10')->and($trip->refresh()->status)->toBe(ShipmentStatus::Departed)
        ->and($trip->certificate()->sole()->left_at->format('Y-m-d H:i'))->toBe("2027-03-{$at}");
})->with([
    'date cells' => [new DateTimeImmutable('2027-03-10'), new DateTimeImmutable('2027-03-10 14:30'), '10 11:30'],
    'plain numbers' => [46456, 0.6041666667, '10 11:30'],
    'a time cell' => ['10-3-2027', new DateTimeImmutable('1899-12-30 14:30'), '10 11:30'],
    'a time cell of a Mac' => ['10-3-2027', new DateTimeImmutable('1904-01-01 14:30'), '10 11:30'],
    'text' => ['10.3.2027', '2:30 م', '10 11:30'],
    'after midnight' => ['2027-03-10', '2027-03-10 00:15', '09 21:15'],
]);

it('knows a column by the names and the letters people here use', function (string $heading, ?string $column) {
    expect(Columns::named($heading))->toBe($column);
})->with([
    ['رقم السیارة', 'plate'], ['تاریخ البوجر', 'issued_on'], ['رقـم بوجر', 'certificate_no'], ["رقم\nالبوجر", 'certificate_no'], ['التأريخ', 'issued_on'], ['الوزن بالكغم', 'weight'],
    ['الوزن الصافي (كغم)', 'weight'], ['الكمية باللتر', 'volume'], ['رقم الختم', 'seal'], ['الأختام', 'seal'], ['عدد السيلات', null], ['مختوم من', null], ['الوزن الفارغ', null],
]);

it('takes one of two columns for the same thing, and the net weight before the gross', function (array $headings, array $cells) {
    $trip = truckAt($this->site);
    $sheet = importRows($this->site, [
        ['رقم البوجر', 'تاريخ البوجر', 'رقم السيارة', 'وزن بالطن', ...$headings],
        ['B-1', '10/03/2027', $trip->vehicle->plate_number, 34.81, ...$cells],
    ]);

    expect(told($sheet))->toBe(['2 confirmed'])
        ->and($trip->certificate()->sole()->only('certificate_no', 'net_kg'))->toBe(['certificate_no' => 'B-1', 'net_kg' => 34810])
        ->and($trip->certificate()->sole()->raw[$headings[0]])->toBe((string) $cells[0]);
})->with([
    'tons and kilograms' => [['الوزن بالكيلو'], [34810]], 'gross before net' => [['الوزن'], [48.2]], 'two dates' => [['تاريخ التحميل'], ['9/3/2027']],
    'the certificate and a receipt' => [['رقم الوصل'], ['99']], 'the truck twice' => [['رقم الشاحنة'], ['99999']],
]);

it('takes the net weight although the gross is named as our own column', function () {
    $trip = truckAt($this->site);
    importRows($this->site, [['رقم البوجر', 'التاريخ', 'رقم السيارة', 'وزن بالطن', 'الوزن الصافي'], ['B-1', '10/03/2027', $trip->vehicle->plate_number, 48.2, 34.81]]);

    expect($trip->certificate()->sole()->net_kg)->toBe(34810);
});

it('reads headings on two lines', function () {
    $trip = truckAt($this->site);
    $sheet = importRows($this->site, [
        ['رقم البوجر', 'التاريخ', 'رقم السيارة', 'الوزن', '', 'رقم السيلات', ''],
        ['', '', '', 'لتر', 'طن', 1, 2],
        ['B-1', '10/03/2027', $trip->vehicle->plate_number, 36000, 34.81, '11', '12'],
    ]);

    expect(told($sheet))->toBe(['3 confirmed'])
        ->and($trip->certificate()->sole()->only('net_kg', 'volume_l', 'seals'))->toBe(['net_kg' => 34810, 'volume_l' => 36000, 'seals' => ['11', '12']]);
});

it('reads every page of the file that people see', function () {
    [$one, $two, $hidden] = [truckAt($this->site), truckAt($this->site), truckAt($this->site)];
    $path = Storage::disk(SheetImport::DISK)->path(Spreadsheet::store([Columns::headings()]));
    $writer = new Writer;
    $writer->openToFile($path);
    $writer->addRow(Row::fromValues(Columns::headings()));
    foreach ([['الأول', $one, 'B-1', true], ['قديم', $hidden, 'B-2', false], ['الثاني', $two, 'B-3', true]] as [$name, $trip, $number, $isVisible]) {
        $writer->addNewSheetAndMakeItCurrent()->setName($name)->setIsVisible($isVisible);
        $writer->addRow(Row::fromValues(Columns::headings()));
        $writer->addRow(Row::fromValues(filledRow($trip, ['certificate_no' => $number])));
    }
    $writer->close();
    $sheet = app(ImportSheet::class)($this->site, 'sheets/test.xlsx', 'x.xlsx', new Origin(User::factory()->create(), Source::Excel));

    expect(told($sheet))->toBe(['الأول 2 confirmed', 'الثاني 2 confirmed'])->and($hidden->certificate()->exists())->toBeFalse();
});

it('reads the rest of the file when a year is mistyped in the time of leaving', function (string $left) {
    [$wrong, $right] = [truckAt($this->site), truckAt($this->site)];
    $sheet = importRows($this->site, [Columns::headings(), filledRow($wrong, ['left_at' => $left]), filledRow($right, ['certificate_no' => 'B-2', 'left_at' => '14:30'])]);

    expect(told($sheet))->toBe(['2 confirmed', '3 confirmed'])
        ->and($wrong->certificate()->sole()->left_at)->toBeNull()->and($wrong->refresh()->status)->toBe(ShipmentStatus::Loaded)
        ->and($right->refresh()->status)->toBe(ShipmentStatus::Departed);
})->with(['0227-03-10 14:30', '10/3/2207 14:30', '10/3/1927 14:30']);

it('does not send a truck on before the time it leaves', function () {
    // It is 18:00 in Baghdad.
    $trip = truckAt($this->site);
    importRows($this->site, [Columns::headings(), filledRow($trip, ['left_at' => '22:00'])]);

    expect($trip->certificate()->sole()->isConfirmed())->toBeTrue()->and($trip->refresh()->status)->toBe(ShipmentStatus::Loaded)->and($trip->departed_at)->toBeNull();
});

it('puts the time of leaving on the next day when the truck came in the evening', function (string $came, string $left, string $at) {
    $trip = truckAt($this->site);
    $this->travelTo("2027-03-{$came}");
    app(MoveShipment::class)($trip, ShipmentStatus::AtLoading, Origin::staff(User::factory()->create()));
    $this->travelTo('2027-03-12 06:00:00');
    importRows($this->site, [Columns::headings(), filledRow($trip, ['left_at' => $left])]);

    expect($trip->certificate()->sole()->left_at->format('d H:i'))->toBe($at)->and($trip->refresh()->status)->toBe(ShipmentStatus::Departed);
})->with([
    // In Baghdad: came at 22:00 and left at 00:30; came at 08:00; told us at 11:05 what was at 11:00.
    ['10 19:00:00', '00:30', '10 21:30'], ['10 05:00:00', '11:00', '10 08:00'], ['10 08:05:00', '11:00', '10 08:00'],
]);

it('does not undo what our staff did when the same file comes again', function () {
    [$corrected, $voided] = [truckAt($this->site), truckAt($this->site)];
    $rows = [Columns::headings(), filledRow($corrected, ['weight' => 20000]), filledRow($voided, ['certificate_no' => 'B-2'])];
    importRows($this->site, $rows);
    $staff = Origin::staff(User::factory()->create());
    app(RecordCertificate::class)($corrected, new CertificateFacts(number: 'B-1', issuedOn: '2027-03-10', netKg: 21000), CertificateBasis::Staff, $staff);
    app(VoidCertificate::class)($voided->certificate()->sole(), $staff, 'كُتب لشحنة أخرى');

    expect(told(importRows($this->site, $rows)))->toBe(['2 unchanged', '3 refused sheet.why.voided'])
        ->and($corrected->certificate()->sole()->net_kg)->toBe(21000)->and($voided->certificate()->exists())->toBeFalse()
        // A row that was put right counts.
        ->and(told(importRows($this->site, [Columns::headings(), filledRow($voided, ['certificate_no' => 'B-3'])])))->toBe(['2 confirmed']);
});

it('judges every row alone and says what is wrong with it', function () {
    [$good, $odd, $twice] = [truckAt($this->site), truckAt($this->site), truckAt($this->site)];
    $elsewhere = truckAt(Site::factory()->create());
    $sheet = importRows($this->site, [
        Columns::headings(),
        filledRow($good),
        filledRow($odd, ['certificate_no' => 'B-2', 'weight' => 20000]),
        filledRow($twice, ['certificate_no' => 'B-1']),
        filledRow($twice, ['certificate_no' => 'B-3', 'plate' => '99999', 'tracking' => '']),
        filledRow($twice, ['certificate_no' => 'B-3', 'plate' => '', 'tracking' => '']),
        filledRow($elsewhere, ['certificate_no' => 'B-4']),
        filledRow($twice, ['certificate_no' => '']),
        filledRow($twice, ['certificate_no' => '', 'issued_on' => '', 'weight' => '']),
        filledRow($good, ['certificate_no' => 'B-9']),
    ]);

    expect(told($sheet))->toBe([
        '2 confirmed', '3 needs_review problem.weight_far', '4 needs_review problem.number_used', '5 refused sheet.why.unknown_plate', '6 refused sheet.why.no_truck',
        '7 refused sheet.why.unknown_tracking', '8 refused problem.number_missing', '9 empty', '10 refused '.__('refusals.company.certificate_done', ['number' => 'B-1']),
    ])->and($elsewhere->certificate()->exists())->toBeFalse();
});

it('does not guess between two trips of the same truck', function () {
    [$one, $two] = [truckAt($this->site), truckAt($this->site)];
    // The same number from two provinces.
    $two->vehicle->update(['plate_number' => $one->vehicle->plate_number, 'plate_region_code' => '22']);

    expect(told(importRows($this->site, [Columns::headings(), filledRow($one, ['tracking' => ''])])))->toBe(['2 refused sheet.why.many'])
        ->and(told(importRows($this->site, [Columns::headings(), filledRow($one)])))->toBe(['2 confirmed']);
});

it('takes one file for all sites of a company', function () {
    $company = Organization::factory()->create();
    $sites = Site::factory()->count(2)->create(['organization_id' => $company->id]);
    $trip = truckAt($sites[1]);

    expect(told(importRows($sites[0], [Columns::headings(), filledRow($trip)])))->toBe(['2 confirmed']);
});

it('refuses a file that is not the sheet, and keeps nothing of it', function (Closure $file) {
    expect(fn () => app(ImportSheet::class)($this->site, $file(), 'x.xlsx', Origin::system()))->toThrow(SheetNotRead::class)
        ->and(SheetImport::count())->toBe(0);
})->with([
    'another table' => [fn () => Spreadsheet::store([['الاسم', 'العمر'], ['أ', 1]])],
    'empty' => [fn () => Spreadsheet::store([[]])],
    'not Excel' => [function () {
        Storage::disk(SheetImport::DISK)->put('sheets/x.xlsx', 'hello');

        return 'sheets/x.xlsx';
    }],
    'unpacks to too much' => [function () {
        $path = Spreadsheet::store([Columns::headings()]);
        $zip = new ZipArchive;
        $zip->open(Storage::disk(SheetImport::DISK)->path($path));
        $zip->addFromString('xl/extra.xml', str_repeat('0', 50_000_001));
        $zip->close();

        return $path;
    }],
    'too long' => [fn () => Spreadsheet::store([Columns::headings(), ...array_fill(0, 1001, ['1'])])],
]);
