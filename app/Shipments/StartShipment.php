<?php

namespace App\Shipments;

use App\Enums\OrderStatus;
use App\Enums\Refusal;
use App\Enums\ShipmentEventType;
use App\Enums\ShipmentStatus;
use App\Events\ShipmentMoved;
use App\Loads\Eligibility;
use App\Models\Driver;
use App\Models\Load;
use App\Models\Order;
use App\Models\Shipment;
use App\Orders\ContractFactory;
use App\Permits\Permits;
use App\Shipments\Pay\TonPay;
use App\Support\Once;
use App\Support\Origin;
use App\Support\Refused;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;

/**
 * Makes shipments: for a driver who took a place, or planned by staff without an announcement
 * and given to a driver then or later.
 */
final class StartShipment
{
    /** Inside AcceptLoad's transaction, which has checked the driver. */
    public function forLoad(Load $load, Driver $driver, Origin $by): Shipment
    {
        return $this->create([
            ...$load->only(['order_id', 'product_id', 'loading_site_id', 'destination_site_id', 'border_site_id', 'driver_fee', 'driver_rate', 'driver_fee_currency', 'factory_rate']),
            'load_id' => $load->id,
            'planned_kg' => $load->planned_kg_per_truck,
            'planned_loading_on' => $load->loading_from,
        ], $driver, $by);
    }

    /**
     * A truck arranged by phone, or our own stock.
     *
     * @param  array<string, mixed>  $data
     *
     * @throws Refused
     */
    public function plan(array $data, ?Driver $driver, Origin $by): Shipment
    {
        return Once::run($by, 'shipment.plan', function () use ($data, $driver, $by): Shipment {
            $shipment = new Shipment(Arr::only($data, ['order_id', 'product_id', 'loading_site_id', 'destination_site_id', 'border_site_id', 'planned_kg', 'planned_loading_on', 'driver_fee', 'driver_rate', 'driver_fee_currency', 'factory_rate']));

            if ($driver) {
                $this->assertFree($shipment, $driver, $by);
            }

            $shipment = $this->create($shipment->getAttributes(), $driver, $by);

            // Given to a driver at once: they hear of it as when it is given later.
            if ($driver) {
                ShipmentMoved::dispatch($shipment, $shipment->events()->firstOrFail());
            }

            return $shipment;
        });
    }

    /** @throws Refused */
    public function assign(Shipment $shipment, Driver $driver, Origin $by): Shipment
    {
        return Once::run($by, 'shipment.assign', function () use ($shipment, $driver, $by): Shipment {
            $shipment = Shipment::query()->lockForUpdate()->findOrFail($shipment->id);

            if ($shipment->status !== ShipmentStatus::Planned) {
                throw new Refused(Refusal::WrongStep);
            }

            $this->assertFree($shipment, $driver, $by);
            $this->saving(fn () => $shipment->fill([...self::carriedBy($driver, $by), 'status' => ShipmentStatus::Assigned])->save());
            Journal::moved($shipment, ShipmentStatus::Planned, $by);

            return $shipment;
        });
    }

    private function assertFree(Shipment $shipment, Driver $driver, Origin $by): void
    {
        $day = Carbon::parse(Load::today())->max($shipment->planned_loading_on ?? Load::today());

        if ($refused = Eligibility::driverRefusal($driver, $day, $shipment->crossesBorder(), $by)) {
            throw $refused;
        }
        if ($refused = Permits::refusal($driver, $shipment, $day->toDateString())) {
            throw $refused;
        }
    }

    /** @param array<string, mixed> $data */
    private function create(array $data, ?Driver $driver, Origin $by): Shipment
    {
        // Locked before its trip is written: two first trucks of one order would each wait for the other.
        $order = isset($data['order_id']) ? Order::query()->lockForUpdate()->find($data['order_id']) : null;

        // Also when a driver presses in the second in which our staff call the order off.
        if ($order && ! $order->status->isOpen()) {
            throw new Refused(Refusal::OrderClosed, ['status' => $order->status->getLabel()]);
        }

        if ($order) {
            ContractFactory::settle($order, (int) $data['loading_site_id']);
        }

        $shipment = new Shipment;

        // By the ton: an estimate, until the factory's scale says how much was loaded.
        if (($data['driver_rate'] ?? null) !== null) {
            $data['driver_fee'] = TonPay::amount((string) $data['driver_rate'], (int) $data['planned_kg']);
        }

        $shipment->fill([...$data, ...$driver ? self::carriedBy($driver, $by) : [], 'status' => $driver ? ShipmentStatus::Assigned : ShipmentStatus::Planned]);
        $this->saving(function () use ($shipment): void {
            $shipment->tracking_no = TrackingNumber::make();
            $shipment->save();
        });

        Journal::write($shipment, ShipmentEventType::Created, $by, ['to_status' => $shipment->status]);

        // The order is under way with its first truck.
        if ($order?->status === OrderStatus::Confirmed) {
            $order->update(['status' => OrderStatus::InProgress]);
        }

        return $shipment;
    }

    /** @return array<string, mixed> the driver, and the truck and company as they are today */
    private static function carriedBy(Driver $driver, Origin $by): array
    {
        return [
            'driver_id' => $driver->id,
            'vehicle_id' => $driver->vehicle_id,
            'plate' => $driver->vehicle?->plate(),
            'trailer_plate' => $driver->vehicle?->trailer_plate,
            'carrier_id' => $driver->organization_id,
            'assigned_at' => $by->at,
        ];
    }

    /** The database has the last word on "one trip at a time". */
    private function saving(callable $save): void
    {
        for ($attempt = 1; ; $attempt++) {
            try {
                $save();

                return;
            } catch (UniqueConstraintViolationException $e) {
                match (true) {
                    str_contains($e->getMessage(), 'active_driver_id') => throw new Refused(Refusal::Busy),
                    str_contains($e->getMessage(), 'active_vehicle_id') => throw new Refused(Refusal::TruckBusy),
                    // The same four random signs on the same day: try others.
                    $attempt < 5 => null,
                    default => throw $e,
                };
            }
        }
    }
}
