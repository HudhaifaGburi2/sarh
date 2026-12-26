<?php

namespace Database\Factories;

use App\Enums\DriverStatus;
use App\Enums\ShipmentStatus;
use App\Enums\SiteType;
use App\Models\Driver;
use App\Models\Product;
use App\Models\Shipment;
use App\Models\Site;
use App\Shipments\TrackingNumber;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Shipment> a planned truck from Iraq to Jordan */
class ShipmentFactory extends Factory
{
    public function definition(): array
    {
        return [
            'tracking_no' => fn (): string => TrackingNumber::make(),
            'product_id' => Product::factory(),
            'loading_site_id' => fn (array $with) => OrderFactory::plantOf($with['order_id'] ?? null),
            'destination_site_id' => Site::factory()->state(['type' => SiteType::Customer, 'city' => 'عمّان', 'country_iso3' => 'JOR']),
            'planned_kg' => 34000,
            'planned_loading_on' => now()->addDays(3),
        ];
    }

    /** With an approved driver, or the one given. */
    public function driven(ShipmentStatus $status = ShipmentStatus::Assigned, ?Driver $driver = null): static
    {
        return $this->state(function () use ($status, $driver): array {
            $driver ??= Driver::factory()->complete(DriverStatus::Approved)->create();

            return [
                'driver_id' => $driver->id, 'vehicle_id' => $driver->vehicle_id, 'plate' => $driver->vehicle->plate(),
                'carrier_id' => $driver->organization_id, 'status' => $status, 'assigned_at' => now(),
            ];
        });
    }
}
