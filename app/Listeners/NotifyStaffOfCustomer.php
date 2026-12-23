<?php

namespace App\Listeners;

use App\Events\DeliveryConfirmed;
use App\Filament\Resources\Shipments\ShipmentResource;
use App\Filament\Support\StaffTray;
use App\Settings\LogisticsSettings;
use App\Support\Weight;
use Illuminate\Contracts\Queue\ShouldQueue;

/** The customer said on their page what arrived. The office looks at once when it is less than it should be. */
class NotifyStaffOfCustomer implements ShouldQueue
{
    public function __construct(private readonly LogisticsSettings $settings) {}

    public function shouldQueue(DeliveryConfirmed $event): bool
    {
        return $event->shipment->deliveryConfirmer?->isStaff() === false;
    }

    public function handle(DeliveryConfirmed $event): void
    {
        $trip = $event->shipment;
        $shortage = (int) $trip->shortageKg();
        $isFine = $trip->seals_intact !== false && $trip->shortagePercent() <= $this->settings->shortage_percent;

        StaffTray::send(
            __('partners.notify.received', ['tracking' => $trip->tracking_no], 'ar'),
            implode(' · ', array_filter([
                $trip->received_kg === null ? __('shipments.delivery.not_weighed', [], 'ar') : Weight::label($trip->received_kg, 'ar'),
                $shortage > 0 ? __('shipments.delivery.shortage', ['kg' => number_format($shortage), 'percent' => $trip->shortagePercent()], 'ar') : null,
                $trip->seals_intact === false ? __('shipments.delivery.seals_broken', [], 'ar') : null,
                $trip->delivery_note,
            ])),
            $isFine ? 'heroicon-o-check-circle' : 'heroicon-o-exclamation-triangle', $isFine ? 'success' : 'danger',
            __('partners.notify.open', [], 'ar'), ShipmentResource::getUrl('view', ['record' => $trip], panel: 'admin'),
        );
    }
}
