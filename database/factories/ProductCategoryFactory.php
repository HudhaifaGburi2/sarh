<?php

namespace Database\Factories;

use App\Enums\ProductColor;
use App\Models\ProductCategory;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/** @extends Factory<ProductCategory> */
class ProductCategoryFactory extends Factory
{
    public function definition(): array
    {
        $en = Str::title($this->faker->unique()->words(2, true));

        return [
            'slug' => Str::slug($en),
            'name' => ['ar' => 'فئة '.$this->faker->unique()->numberBetween(1, 9999), 'en' => $en],
            'tagline' => ['ar' => 'وصف قصير للفئة.', 'en' => 'A short line about the category.'],
            'description' => ['ar' => 'وصف الفئة.', 'en' => 'About the category.'],
            'product_color' => $this->faker->randomElement(ProductColor::cases()),
            'sort' => 0,
            'is_published' => true,
        ];
    }

    public function unpublished(): static
    {
        return $this->state(['is_published' => false]);
    }

    public function englishMissing(): static
    {
        return $this->state(fn (array $attributes) => [
            'name' => ['ar' => $attributes['name']['ar']],
            'tagline' => ['ar' => $attributes['tagline']['ar']],
        ]);
    }
}
