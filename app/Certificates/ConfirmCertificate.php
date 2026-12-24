<?php

namespace App\Certificates;

use App\Enums\CertificateProblem;
use App\Enums\CertificateStatus;
use App\Enums\Refusal;
use App\Enums\ShipmentEventType;
use App\Enums\ShipmentPaperKind;
use App\Enums\ShipmentStatus;
use App\Events\CertificateConfirmed;
use App\Models\CertificateSeal;
use App\Models\LoadingCertificate;
use App\Models\Shipment;
use App\Shipments\Journal;
use App\Shipments\MoveShipment;
use App\Support\Once;
use App\Support\Origin;
use App\Support\Refused;
use App\Support\Weight;
use Illuminate\Database\UniqueConstraintViolationException;

/** A certificate counts from here on: the truck is loaded, with this weight and these seals. */
final class ConfirmCertificate
{
    public function __construct(private readonly CertificateChecks $checks, private readonly MoveShipment $move) {}

    /**
     * Staff looked at what does not fit and accept it.
     *
     * @throws Refused when something is wrong that nobody can accept
     */
    public function __invoke(LoadingCertificate $certificate, Origin $by): LoadingCertificate
    {
        return Once::run($by, 'certificate.confirm', function () use ($certificate, $by): LoadingCertificate {
            $shipment = Shipment::query()->with(['loadingSite', 'product', 'driver', 'vehicle', 'papers'])->lockForUpdate()->findOrFail($certificate->shipment_id);
            $certificate = LoadingCertificate::query()->findOrFail($certificate->id);

            if ($certificate->isConfirmed()) {
                return $certificate;
            }
            if ($certificate->status === CertificateStatus::Void || $shipment->status === ShipmentStatus::Cancelled) {
                throw new Refused(Refusal::WrongStep, ['status' => $certificate->status->getLabel()]);
            }

            // As things stand now: another trip may have taken the number since.
            $certificate->problems = collect($this->checks->problems($shipment, $certificate->facts(), $certificate->basis));
            $certificate->save();

            return $this->locked($shipment, $certificate, $by);
        });
    }

    /** Inside a transaction that holds the shipment and has just checked the certificate. */
    public function locked(Shipment $shipment, LoadingCertificate $certificate, Origin $by): LoadingCertificate
    {
        if ($blocking = $certificate->problems->first(fn (CertificateProblem $problem): bool => $problem->isBlocking())) {
            throw self::blocked($blocking);
        }

        try {
            $certificate->update(['status' => CertificateStatus::Confirmed, 'confirmed_by' => $by->user?->id, 'confirmed_at' => now()]);
            // By their keys: deleting where there is none would lock the gap the next certificate writes its seals into (a deadlock).
            CertificateSeal::destroy($certificate->sealRows()->pluck('id'));
            $certificate->sealRows()->createMany(array_map(fn (string $seal): array => ['issuer' => $certificate->issuer, 'seal_no' => $seal], $certificate->seals));
        } catch (UniqueConstraintViolationException $e) {
            // Two trips with the same number at the same second: the database lets one through.
            throw self::blocked(str_contains($e->getMessage(), 'seal') ? CertificateProblem::SealUsed : CertificateProblem::NumberUsed);
        }

        $shipment->setRelation('certificate', $certificate);
        $this->goOn($shipment, $certificate, $by);
        CertificateConfirmed::dispatch($certificate);

        return $certificate;
    }

    /** The trip moves to "loaded", and to "departed" when it has left. */
    private function goOn(Shipment $shipment, LoadingCertificate $certificate, Origin $by): void
    {
        $note = __('certificates.journal', ['number' => $certificate->certificate_no, 'weight' => Weight::label($certificate->net_kg, 'ar')], 'ar');

        if ($shipment->status->isAfter(ShipmentStatus::Loaded) || $shipment->status === ShipmentStatus::Loaded) {
            Journal::write($shipment, ShipmentEventType::Certificate, $by, ['note' => $note]);

            return;
        }

        // Nobody tells us the minute it was loaded. The best we know: when it left, or when the photo came.
        $at = $certificate->left_at ?? $shipment->paper(ShipmentPaperKind::Certificate)->created_at ?? $by->at;
        ($this->move)($shipment, ShipmentStatus::Loaded, $by->step($at), note: $note);

        // Some write down when it is going to leave. It has not left before that.
        if ($certificate->left_at && ! $certificate->left_at->isFuture()) {
            ($this->move)($shipment, ShipmentStatus::Departed, $by->step($at));
        }
    }

    private static function blocked(CertificateProblem $problem): Refused
    {
        return new Refused(Refusal::CertificateBlocked, ['problem' => $problem->label()]);
    }
}
