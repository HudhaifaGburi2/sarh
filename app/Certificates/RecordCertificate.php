<?php

namespace App\Certificates;

use App\Enums\CertificateBasis;
use App\Enums\Refusal;
use App\Enums\ShipmentStatus;
use App\Events\CertificateNeedsReview;
use App\Models\LoadingCertificate;
use App\Models\SheetImport;
use App\Models\Shipment;
use App\Support\Once;
use App\Support\Origin;
use App\Support\Refused;
use Carbon\CarbonImmutable;

/**
 * Writes down what a certificate says. The manufacturer's row, and what our staff typed from the
 * paper, count at once when nothing is wrong with them. What only a photo says waits for a person.
 */
final class RecordCertificate
{
    public function __construct(private readonly CertificateChecks $checks, private readonly ConfirmCertificate $confirm) {}

    /** @throws Refused when the trip has none, or another one is confirmed already */
    public function __invoke(Shipment $shipment, CertificateFacts $facts, CertificateBasis $basis, Origin $by, ?SheetImport $sheet = null): LoadingCertificate
    {
        return Once::run($by, 'certificate.record', function () use ($shipment, $facts, $basis, $by, $sheet): LoadingCertificate {
            $shipment = Shipment::query()->with(['loadingSite', 'product', 'driver', 'vehicle', 'papers'])->lockForUpdate()->findOrFail($shipment->id);
            self::assertOpen($shipment);
            $certificate = $shipment->certificate()->first();

            if ($certificate?->isConfirmed()) {
                if ($facts->differences($certificate->facts()) !== []) {
                    throw new Refused(Refusal::CertificateDone, ['number' => (string) $certificate->certificate_no]);
                }

                return $certificate;
            }

            // A photo never replaces what a person or the manufacturer wrote; it is compared with it.
            if ($certificate && $basis === CertificateBasis::Photo && $certificate->basis !== CertificateBasis::Photo) {
                [$facts, $basis] = [$certificate->facts(), $certificate->basis];
            }

            $certificate ??= new LoadingCertificate(['shipment_id' => $shipment->id, 'created_by' => $by->user?->id]);
            $certificate->fill([
                'issuer' => $shipment->issuer(),
                'certificate_no' => $facts->number, 'issued_on' => $facts->issuedOn, 'driver_name' => $facts->driverName, 'plate' => $facts->plate,
                'product' => $facts->product, 'consignee' => $facts->consignee, 'volume_l' => $facts->volumeL, 'net_kg' => $facts->netKg,
                'seals' => $facts->seals, 'left_at' => $basis === CertificateBasis::Staff ? $facts->leftAt : self::leftAt($shipment, $facts->leftAt), 'raw' => $facts->raw ?? $certificate->raw,
                'basis' => $basis, 'problems' => $this->checks->problems($shipment, $facts, $basis),
                ...$sheet ? ['sheet_import_id' => $sheet->id] : [],
            ])->save();

            if ($basis !== CertificateBasis::Photo && $certificate->problems->isEmpty()) {
                return $this->confirm->locked($shipment, $certificate, $by);
            }

            // Once for each thing that is wrong, not each time the same file is uploaded.
            if ($certificate->wasRecentlyCreated || $certificate->wasChanged(['problems', 'status'])) {
                CertificateNeedsReview::dispatch($certificate);
            }

            return $certificate;
        });
    }

    /** Manufacturers write the hour alone: half past midnight, for a truck that came at ten in the evening, is the next day. */
    private static function leftAt(Shipment $shipment, ?CarbonImmutable $at): ?CarbonImmutable
    {
        $came = $at ? $shipment->events()->where('to_status', ShipmentStatus::AtLoading)->value('occurred_at') : null;

        // Half a day: a driver may tell us an hour or two late that they are there.
        return $at && $came && $at->addHours(12)->isBefore($came) && ! $at->addDay()->isFuture() ? $at->addDay() : $at;
    }

    /** @throws Refused */
    private static function assertOpen(Shipment $shipment): void
    {
        if (! $shipment->needsCertificate() || $shipment->driver_id === null || in_array($shipment->status, [ShipmentStatus::Cancelled, ShipmentStatus::Closed], true)) {
            throw new Refused(Refusal::WrongStep, ['status' => $shipment->status->getLabel()]);
        }
    }
}
