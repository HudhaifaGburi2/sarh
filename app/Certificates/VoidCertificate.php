<?php

namespace App\Certificates;

use App\Enums\CertificateStatus;
use App\Enums\Refusal;
use App\Enums\ShipmentEventType;
use App\Enums\ShipmentStatus;
use App\Models\LoadingCertificate;
use App\Models\Shipment;
use App\Shipments\Journal;
use App\Support\Once;
use App\Support\Origin;
use App\Support\Refused;

/**
 * Staff take back a certificate written for the wrong trip. Its number and seals are free again.
 * The trip stays where it is, and cannot be closed before it has a right one.
 */
final class VoidCertificate
{
    /** @throws Refused once the trip is closed */
    public function __invoke(LoadingCertificate $certificate, Origin $by, string $reason): LoadingCertificate
    {
        return Once::run($by, 'certificate.void', function () use ($certificate, $by, $reason): LoadingCertificate {
            $shipment = Shipment::query()->lockForUpdate()->findOrFail($certificate->shipment_id);
            $certificate = LoadingCertificate::query()->findOrFail($certificate->id);

            if ($certificate->status === CertificateStatus::Void) {
                return $certificate;
            }
            if ($shipment->status === ShipmentStatus::Closed) {
                throw new Refused(Refusal::WrongStep, ['status' => $shipment->status->getLabel()]);
            }

            $certificate->sealRows()->delete();
            $certificate->update(['status' => CertificateStatus::Void, 'void_reason' => $reason]);
            Journal::write($shipment, ShipmentEventType::CertificateVoid, $by, ['note' => trim($certificate->certificate_no.': '.$reason, ': ')]);

            return $certificate;
        });
    }
}
