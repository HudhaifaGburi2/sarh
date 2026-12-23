<?php

namespace Database\Factories;

use App\Enums\DriverStatus;
use App\Enums\Governorate;
use App\Models\Driver;
use App\Models\User;
use App\Models\Vehicle;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Driver> invented people: never real papers here */
class DriverFactory extends Factory
{
    public function definition(): array
    {
        return [
            'user_id' => User::factory()->state(fn (): array => [
                'email' => null, 'password' => null, 'locale' => 'ar', 'phone_verified_at' => now(),
                'phone_e164' => '+96477'.$this->faker->unique()->numerify('0#######'),
            ]),
            'full_name' => 'سائق تجريبي',
        ];
    }

    /** Every detail filled in (not the photos), so staff can approve it. */
    public function complete(DriverStatus $status = DriverStatus::Submitted): static
    {
        return $this->state(fn (): array => [
            'vehicle_id' => Vehicle::factory(),
            'birth_date' => '1985-05-05',
            'governorate' => Governorate::Baghdad,
            'licence_expires_on' => now()->addYears(2),
            'status' => $status,
        ])->afterCreating(function (Driver $driver): void {
            $driver->privateDetails()->create([
                'national_id' => '1000'.str_pad((string) $driver->id, 8, '0', STR_PAD_LEFT),
                'licence_no' => 'TEST-1234',
                'address' => 'عنوان تجريبي',
            ]);
            $driver->syncDestinations(['IRQ', 'JOR']);
        });
    }
}
