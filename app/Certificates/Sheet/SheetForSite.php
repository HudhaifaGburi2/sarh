<?php

namespace App\Certificates\Sheet;

use App\Enums\CertificateStatus;
use App\Models\Shipment;
use App\Models\Site;
use App\Support\BrandTokens;
use Illuminate\Database\Eloquent\Builder;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\XLSX\Entity\SheetView;
use OpenSpout\Writer\XLSX\Writer;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** The trucks of one loading site that wait for a certificate, as the Excel sheet the manufacturer fills in. */
final class SheetForSite
{
    /** How Excel should keep what is typed: numbers with their zeros in front, dates as dates. */
    private const FORMATS = ['certificate_no' => '@', 'seal' => '@', 'issued_on' => 'yyyy-mm-dd', 'left_at' => 'hh:mm'];

    /** @return Builder<Shipment> on the way there, there, or driven on before we had the certificate */
    public static function waiting(Site $site): Builder
    {
        return Shipment::query()->live()->whereIn('loading_site_id', self::places($site))
            ->whereDoesntHave('certificate', fn ($certificate) => $certificate->where('status', CertificateStatus::Confirmed));
    }

    /** @return Builder<Site> the site, and the others of the same company: they share their numbers */
    public static function places(Site $site): Builder
    {
        return Site::withTrashed()->select('id')->where(fn ($any) => $any->whereKey($site->id)
            ->when($site->organization_id, fn ($same) => $same->orWhere('organization_id', $site->organization_id)));
    }

    /** @throws SheetNotRead when nothing waits there */
    public static function download(Site $site): StreamedResponse
    {
        $trucks = self::waiting($site)->where('loading_site_id', $site->id)->with(['driver', 'vehicle', 'product', 'destination', 'order.merchant'])
            ->orderBy('planned_loading_on')->orderBy('id')->limit(SheetReader::MAX_ROWS)->get();

        if ($trucks->isEmpty()) {
            throw new SheetNotRead('empty');
        }

        $name = implode('-', [__('certificates.sheet.file', [], 'en'), $site->id, now((string) config('sarh.display_timezone'))->format('Y-m-d-Hi')]).'.xlsx';

        return response()->streamDownload(function () use ($trucks): void {
            $writer = new Writer;
            $writer->openToFile('php://output');
            $sheet = $writer->getCurrentSheet();
            $sheet->setName(__('certificates.sheet.name', [], 'ar'));
            $sheet->setSheetView((new SheetView)->withRightToLeft(true)->withFreezeRow(2));
            $sheet->setColumnWidthForRange(16, 1, count(Columns::headings()));
            $sheet->setColumnWidth(6, 1);
            $sheet->setColumnWidth(28, 4, 10);

            $writer->addRow(Row::fromValuesWithStyles(Columns::headings(), self::styles(true), detectFormulas: false));
            $trucks->values()->each(fn (Shipment $truck, int $i) => $writer->addRow(Row::fromValuesWithStyles(self::row($truck, $i + 1), self::styles(false), detectFormulas: false)));
            $writer->close();
        }, $name, ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
    }

    /** @return list<string|int|null> */
    private static function row(Shipment $truck, int $number): array
    {
        $known = [
            'row' => $number,
            'driver_name' => $truck->driver?->full_name,
            'plate' => $truck->vehicle->plate_number ?? $truck->plate,
            'region' => $truck->vehicle ? $truck->vehicle->plate_region_code.$truck->vehicle->plate_letter : null,
            'product' => $truck->product->localized('name', 'ar')->text,
            'consignee' => $truck->order->merchant->name ?? $truck->destination->name,
            'tracking' => $truck->tracking_no,
        ];
        $cells = [];

        foreach (self::keys() as $key) {
            $cells[] = $known[$key] ?? null;
        }

        return $cells;
    }

    /** @return list<Style> the columns to fill in are tinted, headings and cells */
    private static function styles(bool $heading): array
    {
        $tint = ltrim(BrandTokens::get('sand-200'), '#');

        return array_map(fn (string $key): Style => new Style(
            fontBold: $heading,
            backgroundColor: in_array($key, Columns::THEIRS, true) ? $tint : null,
            format: $heading ? null : self::FORMATS[$key] ?? null,
        ), self::keys());
    }

    /** @return list<string> the column of every cell; seals have several */
    private static function keys(): array
    {
        $keys = [];

        foreach (array_keys(__('certificates.sheet.columns', [], 'ar')) as $key) {
            array_push($keys, ...array_fill(0, $key === 'seal' ? Columns::SEALS : 1, $key));
        }

        return $keys;
    }
}
