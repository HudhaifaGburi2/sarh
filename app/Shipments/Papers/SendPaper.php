<?php

namespace App\Shipments\Papers;

use App\Drivers\Reading\ReadingBudget;
use App\Enums\PaperState;
use App\Enums\ReadingStatus;
use App\Enums\Refusal;
use App\Enums\ShipmentEventType;
use App\Enums\ShipmentPaperKind;
use App\Enums\ShipmentStatus;
use App\Jobs\ReadShipmentPaper;
use App\Models\Shipment;
use App\Models\ShipmentPaper;
use App\Shipments\Journal;
use App\Shipments\MoveShipment;
use App\Shipments\TripRules;
use App\Support\Once;
use App\Support\Origin;
use App\Support\PaperPhoto;
use App\Support\Refused;
use App\WeighSlips\RecordWeighSlip;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;

/** A photo of a paper of the trip arrives, from the app, the bot or our staff. */
final class SendPaper
{
    public function __construct(private readonly MoveShipment $move, private readonly ReadingBudget $budget, private readonly TripPapers $papers) {}

    /**
     * @param  UploadedFile|string|null  $file  an upload, or the path of a photo that came another way
     *
     * @throws Refused when the trip does not wait for this paper
     * @throws ValidationException when the file is no photo
     */
    public function __invoke(Shipment $shipment, ShipmentPaperKind $kind, UploadedFile|string|null $file, Origin $by): ShipmentPaper
    {
        $photo = PaperPhoto::clean($file);

        try {
            return Once::run($by, 'shipment.paper', function () use ($shipment, $kind, $photo, $by): ShipmentPaper {
                $shipment = Shipment::query()->with(['loadingSite', 'destination', 'driver', 'papers', 'weighSlip'])->lockForUpdate()->findOrFail($shipment->id);
                match ($kind) {
                    ShipmentPaperKind::Certificate => self::assertCertificateWanted($shipment, $by),
                    ShipmentPaperKind::WeighSlip => self::assertWeighSlipWanted($shipment, $by),
                    ShipmentPaperKind::Receipt => self::assertReceiptWanted($shipment, $by),
                };

                // They photograph the paper at the loading place, so they are there.
                if ($shipment->status === ShipmentStatus::Assigned) {
                    $shipment = ($this->move)($shipment, ShipmentStatus::AtLoading, $by->step());
                }

                $paper = ShipmentPaper::query()->create([
                    'shipment_id' => $shipment->id, 'kind' => $kind, 'source' => $by->source, 'created_by' => $by->user?->id,
                    'status' => $kind->isRead() ? ReadingStatus::Queued : ReadingStatus::Kept,
                ]);
                $paper->keepPhoto($photo);
                Journal::write($shipment, ShipmentEventType::Paper, $by, ['note' => $kind->label('ar')]);

                if ($kind->isRead()) {
                    $this->read($shipment, $paper);
                }
                // The customer signed for it, so it is delivered.
                if ($kind === ShipmentPaperKind::Receipt && ! $shipment->isDelivered()) {
                    ($this->move)($shipment, ShipmentStatus::Delivered, $by->step());
                }

                return $paper;
            });
        } finally {
            @unlink($photo);
        }
    }

    /** Only for drivers who agreed that a photo goes to the reading provider. A person reads the others. */
    private function read(Shipment $shipment, ShipmentPaper $paper): void
    {
        $reason = $shipment->driver?->reading_consent_at ? $this->budget->take($shipment->driver) : 'no consent';

        if ($reason) {
            $this->papers->notRead($paper, $reason);
        } else {
            ReadShipmentPaper::dispatch($paper);
        }
    }

    /** @throws Refused */
    private static function assertCertificateWanted(Shipment $shipment, Origin $by): void
    {
        $open = $by->isStaff()
            ? ! in_array($shipment->status, [ShipmentStatus::Planned, ShipmentStatus::Cancelled, ShipmentStatus::Closed], true)
            : $shipment->status->isLive();

        if (! $open || ! $shipment->needsCertificate()) {
            throw new Refused(Refusal::WrongStep, ['status' => $shipment->status->getLabel()]);
        }
        if (TripPapers::certificate($shipment) === PaperState::Confirmed) {
            throw new Refused(Refusal::CertificateDone, ['number' => (string) $shipment->certificate?->certificate_no]);
        }
    }

    /**
     * From the loading until staff have confirmed the weight. It holds up nothing.
     *
     * @throws Refused
     */
    private static function assertWeighSlipWanted(Shipment $shipment, Origin $by): void
    {
        if (! RecordWeighSlip::isOpen($shipment) || (! $by->isStaff() && $shipment->weighSlip?->isConfirmed())) {
            throw new Refused(Refusal::WrongStep, ['status' => $shipment->status->getLabel()]);
        }
    }

    /**
     * At the customer; or later, when the first photo was not good or there was none.
     *
     * @throws Refused
     */
    private static function assertReceiptWanted(Shipment $shipment, Origin $by): void
    {
        $open = $shipment->status === ShipmentStatus::Delivered
            || ($by->isStaff() ? $shipment->status->isLive() && TripRules::isLoaded($shipment) : TripRules::isAtCustomer($shipment));

        if (! $open) {
            throw new Refused(Refusal::WrongStep, ['status' => $shipment->status->getLabel()]);
        }
        if ($shipment->delivery_confirmed_at && ! $by->isStaff()) {
            throw new Refused(Refusal::DeliveryDone);
        }
    }
}
