<?php

namespace Database\Factories;

use App\Enums\SiteType;
use App\Models\Order;
use App\Models\Organization;
use App\Models\Product;
use App\Models\Site;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Order> */
class OrderFactory extends Factory
{
    public function definition(): array
    {
        return [
            'merchant_id' => Organization::factory(),
            'product_id' => Product::factory(),
            'quantity_kg' => 500000,
            'destination_site_id' => Site::factory()->state(['type' => SiteType::Customer, 'city' => 'عمّان', 'country_iso3' => 'JOR']),
        ];
    }

    /** The factory of an order, for its loads and trucks: all of them are loaded at one. */
    public static function plantOf(?int $order): int
    {
        $order = Order::query()->find($order);
        $plant = $order->loading_site_id ?? Site::factory()->create(['city' => 'بيجي'])->id;
        $order?->forceFill(['loading_site_id' => $plant])->saveQuietly();

        return $plant;
    }
}
