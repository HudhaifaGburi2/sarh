<?php

namespace Database\Factories;

use App\Enums\SiteType;
use App\Models\Site;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Site> */
class SiteFactory extends Factory
{
    public function definition(): array
    {
        return ['type' => SiteType::Manufacturer, 'name' => $this->faker->city().' plant', 'country_iso3' => 'IRQ'];
    }
}
