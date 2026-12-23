<?php

namespace App\Listeners;

use App\Enums\ShipmentPaperKind;
use App\Enums\ShipmentStatus;
use App\Enums\Source;
use App\Events\ShipmentMoved;
use App\Filament\Resources\Shipments\ShipmentResource;
use App\Filament\Support\StaffTray;
use Illuminate\Contracts\Queue\ShouldQueue;

/** The office hears that a truck was delivered: they confirm what arrived and pay the driver. */
class NotifyStaffOfDelivery implements ShouldQueue
{
    public function shouldQueue(ShipmentMoved $event): bool
    {
        // When the customer says it, they say what arrived too: NotifyStaffOfCustomer.
        return $event->event->to_status === ShipmentStatus::Delivered && ! in_array($event->event->source, [Source::Admin, Source::Company], true);
    }

    public function handle(ShipmentMoved $event): void
    {
        $trip = $event->shipment;
        $hasReceipt = $trip->papers()->where('kind', ShipmentPaperKind::Receipt)->exists();

        StaffTray::send(
            __('shipments.notify.delivered', ['tracking' => $trip->tracking_no], 'ar'),
            implode(' · ', array_filter([$trip->driver?->full_name, $trip->destination->name, $hasReceipt ? null : __('shipments.delivery.no_receipt', [], 'ar')])),
            'heroicon-o-check-circle', $hasReceipt ? 'success' : 'warning',
            __('shipments.notify.open', [], 'ar'), ShipmentResource::getUrl('view', ['record' => $trip], panel: 'admin'),
        );
    }
}
