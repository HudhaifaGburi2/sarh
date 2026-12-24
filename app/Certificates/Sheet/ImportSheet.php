<?php

namespace App\Certificates\Sheet;

use App\Certificates\CertificateChecks;
use App\Certificates\CertificateFacts;
use App\Certificates\RecordCertificate;
use App\Enums\CertificateBasis;
use App\Enums\CertificateProblem;
use App\Enums\CertificateStatus;
use App\Enums\ShipmentStatus;
use App\Models\LoadingCertificate;
use App\Models\SheetImport;
use App\Models\Shipment;
use App\Models\Site;
use App\Support\Origin;
use App\Support\Refused;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;

/**
 * A sheet comes back from a manufacturer. Every row stands alone: a bad one is reported with its
 * reason and the good ones count. The same file again changes nothing.
 */
final class ImportSheet
{
    public function __construct(private readonly RecordCertificate $record) {}

    /**
     * @param  string  $path  on the private disk, where the file stays
     *
     * @throws SheetNotRead
     */
    public function __invoke(Site $site, string $path, string $name, Origin $by): SheetImport
    {
        $rows = SheetReader::read(Storage::disk(SheetImport::DISK)->path($path));
        $sheet = SheetImport::query()->create([
            'loading_site_id' => $site->id, 'file_name' => mb_substr($name, 0, 190), 'path' => $path, 'source' => $by->source, 'created_by' => $by->user?->id,
        ]);
        $waiting = SheetForSite::waiting($site)->with(['vehicle', 'loadingSite'])->get();
        $report = array_map(fn (array $row): array => ['row' => $row['line'], ...$this->row($sheet, $site, $row, $waiting, $by)], $rows);
        $count = array_count_values(array_column($report, 'result'));

        $sheet->update([
            'rows' => $report,
            ...array_map(fn (string $result): int => $count[$result] ?? 0, ['confirmed' => 'confirmed', 'needs_review' => 'needs_review', 'refused' => 'refused', 'unchanged' => 'unchanged']),
        ]);

        return $sheet;
    }

    /**
     * @param  array{line: int|string, cells: array<string, string>, raw: array<string, string>}  $row
     * @param  Collection<int, Shipment>  $waiting
     * @return array{result: string, number: string|null, tracking: string|null, why: list<string>} $why: keys in the certificates texts, or a sentence
     */
    private function row(SheetImport $sheet, Site $site, array $row, Collection $waiting, Origin $by): array
    {
        $cell = $row['cells'];
        $number = CertificateFacts::code($cell['certificate_no'] ?? '');
        $said = fn (string $result, ?Shipment $trip = null, string ...$why): array => [
            'result' => $result, 'number' => $number, 'tracking' => $trip->tracking_no ?? CertificateFacts::code($cell['tracking'] ?? ''), 'why' => array_values($why),
        ];

        if ($number === null) {
            $started = array_intersect_key($cell, array_flip(Columns::THEIRS)) !== [];

            return $started ? $said('refused', null, 'problem.'.CertificateProblem::NumberMissing->value) : $said('empty');
        }

        $trip = $this->trip($site, $cell, $number, $waiting);

        if (is_string($trip)) {
            return $said('refused', null, "sheet.why.{$trip}");
        }

        // This very row came before, and our staff corrected it or took it back since: an old file does not undo that.
        $before = LoadingCertificate::query()->where('shipment_id', $trip->id)->latest('id')->first();

        if ($before && $before->raw == $row['raw'] && $before->status === CertificateStatus::Void) {
            return $said('refused', $trip, 'sheet.why.voided');
        }
        if ($before && $before->raw == $row['raw'] && $before->status === CertificateStatus::NeedsReview && $before->basis === CertificateBasis::Staff) {
            return $said('unchanged', $trip);
        }

        $known = $trip->certificate()->value('status') === CertificateStatus::Confirmed;
        $facts = CertificateFacts::fromText(
            $number, $cell['issued_on'] ?? null, $cell['driver_name'] ?? null, $cell['plate'] ?? null, $cell['product'] ?? null, $cell['consignee'] ?? null,
            $cell['volume'] ?? null, $cell['weight'] ?? null, $cell['seal'] ?? null, $cell['left_at'] ?? null, $row['raw'],
        );

        try {
            $certificate = ($this->record)($trip, $facts, CertificateBasis::Manufacturer, $by, $sheet);
        } catch (Refused $e) {
            return $said('refused', $trip, $by->user?->isStaff() ? $e->forStaff() : $e->forCompany());
        }

        return match (true) {
            $known => $said('unchanged', $trip),
            $certificate->isConfirmed() => $said('confirmed', $trip),
            default => $said('needs_review', $trip, ...$certificate->problems->map(fn (CertificateProblem $problem): string => "problem.{$problem->value}")),
        };
    }

    /**
     * @param  array<string, string>  $cell
     * @param  Collection<int, Shipment>  $waiting
     * @return Shipment|string the trip, or why there is none
     */
    private function trip(Site $site, array $cell, string $number, Collection $waiting): Shipment|string
    {
        if ($tracking = CertificateFacts::code($cell['tracking'] ?? '')) {
            return Shipment::query()->whereIn('loading_site_id', SheetForSite::places($site))->where('tracking_no', $tracking)
                ->whereNotIn('status', [ShipmentStatus::Planned, ShipmentStatus::Cancelled])->first() ?? 'unknown_tracking';
        }
        if (! isset($cell['plate'])) {
            return 'no_truck';
        }

        $trucks = $waiting->filter(fn (Shipment $trip): bool => $trip->vehicle !== null && CertificateChecks::samePlate($cell['plate'], $trip));

        if ($trucks->count() === 1) {
            return $trucks->first();
        }

        // Not waiting any more: this very certificate may have been taken in from an earlier file.
        $before = LoadingCertificate::query()->with('shipment.vehicle')->where('certificate_no', $number)->where('status', CertificateStatus::Confirmed)
            ->whereHas('shipment', fn ($trip) => $trip->whereIn('loading_site_id', SheetForSite::places($site)))->first()?->shipment;

        return match (true) {
            $before && CertificateChecks::samePlate($cell['plate'], $before) => $before,
            $trucks->count() > 1 => 'many',
            default => 'unknown_plate',
        };
    }
}
