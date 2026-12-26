<?php

namespace Database\Factories;

use App\Enums\LoadStatus;
use App\Enums\SiteType;
use App\Models\Load;
use App\Models\Product;
use App\Models\Site;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Load> an announcement in Iraq to Jordan, loading in three days */
class LoadFactory extends Factory
{
    public function definition(): array
    {
        return [
            'product_id' => Product::factory(),
            'loading_site_id' => fn (array $with) => OrderFactory::plantOf($with['order_id'] ?? null),
            'destination_site_id' => Site::factory()->state(['type' => SiteType::Customer, 'city' => 'عمّان', 'country_iso3' => 'JOR']),
            'total_quantity_kg' => 1000000,
            'trucks_needed' => 5,
            'planned_kg_per_truck' => 34000,
            'driver_fee' => 1250,
            'loading_from' => now()->addDays(3),
            'loading_to' => now()->addDays(5),
            'created_by' => User::factory(),
        ];
    }

    public function open(int $trucks = 5): static
    {
        return $this->state(['trucks_needed' => $trucks])->afterCreating(
            fn (Load $load) => $load->forceFill(['status' => LoadStatus::Open, 'opened_at' => now()])->save(),
        );
    }
}
