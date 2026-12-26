<?php

namespace App\Listeners;

use App\Enums\ShipmentStatus;
use App\Events\ShipmentMoved;
use App\Filament\Resources\Orders\OrderResource;
use App\Filament\Support\StaffTray;
use App\Merchants\MerchantOrders;
use App\Support\Weight;
use Illuminate\Contracts\Queue\ShouldQueue;

/** The last truck of an order was delivered: the office looks at it and completes the order. */
class NotifyStaffOfOrder implements ShouldQueue
{
    public function shouldQueue(ShipmentMoved $event): bool
    {
        return $event->event->to_status === ShipmentStatus::Delivered && $event->shipment->order_id !== null;
    }

    public function handle(ShipmentMoved $event): void
    {
        $order = $event->shipment->order()->with('merchant')->first();

        if (! $order?->status->isOpen() || ! $order->hasArrived()) {
            return;
        }

        StaffTray::send(
            __('loads.notify.arrived', ['order' => $order->reference], 'ar'),
            implode(' · ', array_filter([$order->merchant->name, $order->contract_reference, __('loads.notify.arrived_body', [
                'delivered' => Weight::label(MerchantOrders::progress($order)['delivered'], 'ar'), 'total' => Weight::label($order->quantity_kg, 'ar'),
            ], 'ar')])),
            'heroicon-o-check-badge', 'success', __('loads.notify.open_order', [], 'ar'), OrderResource::getUrl('view', ['record' => $order], panel: 'admin'),
        );
    }
}
