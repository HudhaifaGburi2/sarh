<?php

namespace Database\Factories;

use App\Models\Product;
use App\Models\ProductCategory;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Product> */
class ProductFactory extends Factory
{
    public function definition(): array
    {
        $grade = $this->faker->unique()->numerify('##/##');

        return [
            'category_id' => ProductCategory::factory(),
            'slug' => str_replace('/', '-', $grade),
            'name' => ['ar' => "بيتومين {$grade}", 'en' => "Bitumen {$grade}"],
            'grade_code' => $grade,
            'standard' => 'ASTM D946',
            'summary' => ['ar' => 'درجة اختراق للطرق.', 'en' => 'A penetration grade for roads.'],
            'description' => ['ar' => '<p>وصف الدرجة.</p>', 'en' => '<p>About the grade.</p>'],
            'origin' => ['ar' => 'العراق', 'en' => 'Iraq'],
            'loading_ports' => ['ar' => ['أم قصر'], 'en' => ['Umm Qasr']],
            'min_order_mt' => 100,
            'packing_options' => ['drums_180kg'],
            'key_specs' => [],
            'is_featured' => false,
            'is_published' => true,
            'sort' => 0,
        ];
    }

    public function unpublished(): static
    {
        return $this->state(['is_published' => false]);
    }
}
