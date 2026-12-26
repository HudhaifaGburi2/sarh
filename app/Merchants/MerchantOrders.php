<?php

namespace App\Merchants;

use App\Enums\ShipmentStatus;
use App\Models\Order;
use App\Models\Organization;
use App\Models\Shipment;
use Illuminate\Database\Eloquent\Collection;

/**
 * What a merchant sees of what they bought and of the trucks that bring it. Pages show from it
 * only the truck, the road, the weights and the times: never our supplier, the driver or a price.
 */
final class MerchantOrders
{
    public const TRIP = ['product', 'loadingSite', 'destination', 'certificate', 'weighSlip', 'events', 'announcement', 'driver'];

    /** @return Collection<int, Order> newest first, each with its trucks */
    public static function of(Organization $company): Collection
    {
        return Order::query()->where('merchant_id', $company->id)->with([
            'product', 'destination',
            'shipments' => fn ($trips) => $trips->with(self::TRIP)->where('status', '!=', ShipmentStatus::Cancelled)->orderByDesc('id'),
        ])->latest('id')->limit(30)->get();
    }

    public static function truck(Organization $company, string $tracking): ?Shipment
    {
        return Shipment::query()->with([...self::TRIP, 'papers', 'order'])->where('tracking_no', $tracking)
            ->whereRelation('order', 'merchant_id', $company->id)->first();
    }

    /** @return array{delivered: int, moving: int, trucks: int, trucks_delivered: int} kilograms and trucks; moving: loaded and on the way */
    public static function progress(Order $order): array
    {
        $order->loadMissing(['shipments.weighSlip', 'shipments.certificate']);
        $delivered = $order->shipments->filter(fn (Shipment $trip): bool => $trip->isDelivered());
        $moving = $order->shipments->filter(fn (Shipment $trip): bool => $trip->status->isLive() && ! $trip->status->isBeforeLoading());
        $kg = fn (Shipment $trip): int => $trip->received_kg ?? $trip->loadedKg() ?? $trip->planned_kg;

        return ['delivered' => (int) $delivered->sum($kg), 'moving' => (int) $moving->sum($kg), 'trucks' => $order->shipments->count(), 'trucks_delivered' => $delivered->count()];
    }
}
