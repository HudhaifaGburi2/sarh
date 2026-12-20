<?php

namespace Database\Factories;

use App\Models\QuoteNote;
use App\Models\QuoteRequest;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<QuoteNote> */
class QuoteNoteFactory extends Factory
{
    public function definition(): array
    {
        return [
            'quote_request_id' => QuoteRequest::factory(),
            'user_id' => null,
            'body' => $this->faker->sentence(),
        ];
    }
}
