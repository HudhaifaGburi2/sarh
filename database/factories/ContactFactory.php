<?php

namespace Database\Factories;

use App\Models\Contact;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Contact> */
class ContactFactory extends Factory
{
    protected $model = Contact::class;

    public function definition(): array
    {
        return [
            'phone_e164' => '+96279'.fake()->unique()->numerify('#######'),
            'name' => fake()->name(),
            'company' => fake()->company(),
            'country_iso3' => 'JOR',
            'locale' => 'ar',
            'last_request_at' => now(),
        ];
    }
}
