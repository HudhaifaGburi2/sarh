<?php

namespace App\Shipments\Papers;

use App\Certificates\CertificateFacts;
use App\Certificates\RecordCertificate;
use App\Drivers\Reading\PaperReading;
use App\Enums\CertificateBasis;
use App\Enums\CertificateProblem;
use App\Enums\CertificateStatus;
use App\Enums\PaperState;
use App\Enums\ReadingStatus;
use App\Enums\ShipmentPaperKind;
use App\Enums\ShipmentStatus;
use App\Events\CertificateNeedsReview;
use App\Events\ShipmentPaperRead;
use App\Models\Shipment;
use App\Models\ShipmentPaper;
use App\Support\Origin;
use App\Support\Refused;
use App\WeighSlips\RecordWeighSlip;
use Illuminate\Support\Facades\DB;

/** What the photos of a trip's papers mean: for the driver now, and for the trip once they are read. */
final class TripPapers
{
    /** After this many photos of "something else" we believe the driver, and a person looks. */
    private const TRIES = 2;

    public function __construct(private readonly RecordCertificate $record, private readonly RecordWeighSlip $weigh) {}

    /** What the driver has to do about بوجر. */
    public static function certificate(Shipment $shipment): PaperState
    {
        $shipment->loadMissing(['loadingSite', 'papers', 'certificate']);

        if (! $shipment->needsCertificate() || in_array($shipment->status, [ShipmentStatus::Planned, ShipmentStatus::Cancelled, ShipmentStatus::Closed], true)) {
            return PaperState::None;
        }

        $photos = $shipment->papers->where('kind', ShipmentPaperKind::Certificate);
        $last = $photos->first();

        if ($shipment->certificate?->isConfirmed()) {
            return $last ? PaperState::Confirmed : PaperState::Optional;
        }

        return match (true) {
            // First the driver says they are there.
            $last === null => $shipment->status === ShipmentStatus::Assigned ? PaperState::None : PaperState::Wanted,
            $last->isBeingRead() => PaperState::Reading,
            $last->showsSomethingElse() && $photos->count() < self::TRIES => PaperState::Again,
            default => PaperState::Sent,
        };
    }

    /** What the driver has to do about ورقة القبان. The trip goes on without it. */
    public static function weighSlip(Shipment $shipment): PaperState
    {
        $shipment->loadMissing(['loadingSite', 'papers', 'weighSlip']);

        return match (true) {
            ! RecordWeighSlip::isOpen($shipment), $shipment->status === ShipmentStatus::Assigned => PaperState::None,
            (bool) $shipment->weighSlip?->isConfirmed() => PaperState::Confirmed,
            $shipment->paper(ShipmentPaperKind::WeighSlip) !== null => PaperState::Sent,
            default => PaperState::Wanted,
        };
    }

    /** What the driver has to do about the delivery receipt. Without one they may say so and go on. */
    public static function receipt(Shipment $shipment): PaperState
    {
        $shipment->loadMissing('papers');
        $has = $shipment->paper(ShipmentPaperKind::Receipt) !== null;

        return match (true) {
            $shipment->status === ShipmentStatus::Arrived => PaperState::Wanted,
            $shipment->status !== ShipmentStatus::Delivered => $has ? PaperState::Confirmed : PaperState::None,
            $shipment->delivery_confirmed_at !== null => $has ? PaperState::Confirmed : PaperState::None,
            default => $has ? PaperState::Sent : PaperState::Wanted,
        };
    }

    public function received(ShipmentPaper $paper, PaperReading $answer): void
    {
        $paper->fill(['model' => $answer->model, 'input_tokens' => $answer->inputTokens, 'output_tokens' => $answer->outputTokens]);

        if (! $answer->found) {
            $this->notRead($paper, ShipmentPaper::NOT_THIS_PAPER);

            return;
        }

        $paper->update(['status' => ReadingStatus::Check, 'values' => $answer->values, 'problems' => $answer->problems]);

        if ($paper->kind === ShipmentPaperKind::WeighSlip) {
            $this->weigh->fromPhoto($paper);

            return;
        }

        $this->pass($paper);
        ShipmentPaperRead::dispatch($paper);
    }

    /** No answer: a person reads the photo, unless the driver should take it again. */
    public function notRead(ShipmentPaper $paper, string $reason): void
    {
        $paper->update(['status' => ReadingStatus::Failed, 'reason' => $reason]);

        if ($paper->kind === ShipmentPaperKind::WeighSlip) {
            $this->weigh->fromPhoto($paper);

            return;
        }
        if (self::certificate($paper->shipment()->firstOrFail()) !== PaperState::Again) {
            $this->pass($paper);
        }

        ShipmentPaperRead::dispatch($paper);
    }

    /** A worker that died leaves its photo unread for ever: a person reads it. */
    public function rescueLost(): void
    {
        ShipmentPaper::query()->where('status', ReadingStatus::Queued)->where('created_at', '<', now()->subMinutes(ShipmentPaper::STUCK_AFTER_MINUTES))
            ->eachById(fn (ShipmentPaper $paper) => rescue(fn () => $this->notRead($paper, 'worker gone')));
    }

    /** What the photo says goes to the certificate, or is held against the one that is there. */
    private function pass(ShipmentPaper $paper): void
    {
        DB::transaction(function () use ($paper): void {
            $shipment = Shipment::query()->with('certificate')->lockForUpdate()->findOrFail($paper->shipment_id);

            // Photographed again since, or the trip was cancelled or closed: nobody could answer for it there any more.
            if ($shipment->paper($paper->kind)?->id !== $paper->id || in_array($shipment->status, [ShipmentStatus::Cancelled, ShipmentStatus::Closed], true)) {
                return;
            }

            $certificate = $shipment->certificate;

            if (! $certificate?->isConfirmed()) {
                try {
                    ($this->record)($shipment, CertificateFacts::fromPhoto($paper, all: true), CertificateBasis::Photo, Origin::system());
                } catch (Refused) {
                    // The trip takes none any more: the photo stays with it, and nothing waits for it.
                }

                return;
            }

            if ($certificate->facts()->differences(CertificateFacts::fromPhoto($paper)) !== []) {
                $certificate->update([
                    'status' => CertificateStatus::NeedsReview,
                    'problems' => $certificate->problems->push(CertificateProblem::PhotoDiffers)->unique()->values(),
                ]);
                CertificateNeedsReview::dispatch($certificate);
            }
        });
    }
}
