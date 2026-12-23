<?php

namespace App\Listeners;

use App\Enums\CertificateProblem;
use App\Events\CertificateNeedsReview;
use App\Filament\Resources\Shipments\ShipmentResource;
use App\Filament\Support\StaffTray;
use Illuminate\Contracts\Queue\ShouldQueue;

/** The office hears that a certificate waits for a person, and why. */
class NotifyStaffOfCertificate implements ShouldQueue
{
    public function handle(CertificateNeedsReview $event): void
    {
        $certificate = $event->certificate;
        $trip = $certificate->shipment;

        StaffTray::send(
            __('certificates.notify.review', ['tracking' => $trip->tracking_no], 'ar'),
            $certificate->problems->map(fn (CertificateProblem $problem): string => $problem->label('ar'))->implode(' ') ?: null,
            'heroicon-o-document-check', 'warning', __('certificates.notify.open', [], 'ar'), ShipmentResource::getUrl('view', ['record' => $trip], panel: 'admin'),
        );
    }
}
