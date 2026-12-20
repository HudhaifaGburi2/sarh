<?php

namespace Database\Factories;

use App\Enums\Incoterm;
use App\Enums\PaymentTerms;
use App\Enums\QuoteStatus;
use App\Models\QuoteRequest;
use App\Support\References;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<QuoteRequest> */
class QuoteRequestFactory extends Factory
{
    public function definition(): array
    {
        return [
            'reference' => fn () => References::next('QR'),
            'locale' => 'ar',
            'product_id' => null,
            'product_snapshot' => [
                'name' => 'بيتومين 60/70',
                'grade_code' => '60/70',
                'standard' => 'ASTM D946',
                'category' => 'البيتومين',
                'key_specs' => ['الاختراق عند 25 °م 60–70 0.1 mm'],
                'photo_url' => null,
                'url' => null,
            ],
            'customer_name' => $this->faker->name(),
            'company' => $this->faker->company(),
            'country_iso3' => $this->faker->randomElement(['JOR', 'SAU', 'ARE', 'IRQ', 'IND']),
            'destination_port' => $this->faker->randomElement(['Aqaba', 'Jeddah', 'Jebel Ali', 'Umm Qasr', 'Mundra']),
            'phone_e164' => '+9627'.$this->faker->numerify('########'),
            'email' => $this->faker->safeEmail(),
            'quantity_mt' => $this->faker->randomElement([500, 1000, 5000]),
            'packing_key' => 'drums_180kg',
            'incoterm' => Incoterm::Cif,
            'delivery_window' => now()->addMonths(2)->format('Y-m'),
            'payment_terms' => PaymentTerms::LetterOfCredit,
            'notes' => null,
            'consent_at' => now(),
            'status' => QuoteStatus::New,
        ];
    }

    public function status(QuoteStatus $status): static
    {
        return $this->state(['status' => $status]);
    }
}
