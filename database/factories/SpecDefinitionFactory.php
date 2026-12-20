<?php

namespace Database\Factories;

use App\Enums\SpecGroup;
use App\Models\SpecDefinition;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<SpecDefinition> */
class SpecDefinitionFactory extends Factory
{
    public function definition(): array
    {
        return [
            'key' => $this->faker->unique()->lexify('spec_??????'),
            'label' => ['ar' => 'خاصية', 'en' => 'Property'],
            'unit' => '°C',
            'test_method' => 'ASTM D36',
            'group' => SpecGroup::Physical,
            'sort' => 0,
        ];
    }
}
