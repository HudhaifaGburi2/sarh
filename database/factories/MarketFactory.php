<?php

namespace Database\Factories;

use App\Models\Market;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Market> */
class MarketFactory extends Factory
{
    public function definition(): array
    {
        return [
            'country_iso3' => strtoupper($this->faker->unique()->lexify('???')),
            'name' => ['ar' => 'بلد', 'en' => 'Country'],
            'is_active' => true,
            'latitude' => $this->faker->latitude(),
            'longitude' => $this->faker->longitude(),
            'sort' => 0,
        ];
    }
}
