<?php

namespace Database\Factories;

use App\Models\Product;
use App\Models\ProductSpec;
use App\Models\SpecDefinition;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<ProductSpec> */
class ProductSpecFactory extends Factory
{
    public function definition(): array
    {
        return [
            'product_id' => Product::factory(),
            'spec_definition_id' => SpecDefinition::factory(),
            'value_min' => 60,
            'value_max' => 70,
            'value_text' => null,
            'is_typical' => false,
            'sort' => 0,
        ];
    }
}
