<?php

namespace Database\Factories;

use App\Models\Vehicle;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Vehicle> invented plates and papers */
class VehicleFactory extends Factory
{
    public function definition(): array
    {
        return [
            'plate_number' => $this->faker->unique()->numerify('9####'),
            'plate_letter' => 'X',
            'plate_region_code' => '11',
            'make' => 'Volvo',
            'registration_no' => $this->faker->numerify('REG-####'),
            'registration_expires_on' => now()->addYear(),
        ];
    }
}
