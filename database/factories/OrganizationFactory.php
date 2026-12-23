<?php

namespace Database\Factories;

use App\Enums\OrganizationStatus;
use App\Enums\OrganizationType;
use App\Models\Organization;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Organization> */
class OrganizationFactory extends Factory
{
    public function definition(): array
    {
        return [
            'type' => OrganizationType::Merchant,
            'name' => $this->faker->company(),
            'country_iso3' => 'IRQ',
            'status' => OrganizationStatus::Approved,
        ];
    }

    public function carrier(): static
    {
        return $this->state(['type' => OrganizationType::Carrier]);
    }
}
