<?php

namespace Database\Factories;

use App\Models\Page;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Page> */
class PageFactory extends Factory
{
    protected $model = Page::class;

    public function definition(): array
    {
        return [
            'slug' => 'about',
            'title' => ['ar' => 'صفحة', 'en' => 'Page'],
            'summary' => ['ar' => 'وصف قصير.', 'en' => 'A short description.'],
            'is_published' => true,
            'sort' => 0,
        ];
    }

    public function draft(): static
    {
        return $this->state(['is_published' => false]);
    }
}
