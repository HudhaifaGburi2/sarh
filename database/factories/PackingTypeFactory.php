<?php

namespace Database\Factories;

use App\Models\PackingType;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<PackingType> */
class PackingTypeFactory extends Factory
{
    public function definition(): array
    {
        return [
            'key' => $this->faker->unique()->lexify('packing_????'),
            'name' => ['ar' => 'تعبئة', 'en' => 'Packing'],
            'description' => ['ar' => 'وصف التعبئة.', 'en' => 'About the packing.'],
            'icon' => 'package',
            'sort' => 0,
        ];
    }
}
