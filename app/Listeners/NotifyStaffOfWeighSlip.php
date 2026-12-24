<?php

namespace App\Listeners;

use App\Enums\SlipProblem;
use App\Events\WeighSlipNeedsReview;
use App\Filament\Resources\Shipments\ShipmentResource;
use App\Filament\Support\StaffTray;
use App\WeighSlips\SlipChecks;
use Illuminate\Contracts\Queue\ShouldQueue;

/** The office hears that a weighbridge slip waits to be confirmed, and what does not fit. */
class NotifyStaffOfWeighSlip implements ShouldQueue
{
    public function __construct(private readonly SlipChecks $checks) {}

    public function handle(WeighSlipNeedsReview $event): void
    {
        $slip = $event->slip->refresh();
        $trip = $slip->shipment()->firstOrFail();

        if ($slip->isConfirmed()) {
            return;
        }

        StaffTray::send(
            __('weighing.notify.review', ['tracking' => $trip->tracking_no], 'ar'),
            implode(' ', array_map(fn (SlipProblem $problem): string => $problem->label('ar'), $this->checks->problems($trip, $slip))) ?: null,
            'heroicon-o-scale', 'warning', __('certificates.notify.open', [], 'ar'), ShipmentResource::getUrl('view', ['record' => $trip], panel: 'admin'),
        );
    }
}
