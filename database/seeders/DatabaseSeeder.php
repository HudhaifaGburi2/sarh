<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([RolesSeeder::class, ReferenceDataSeeder::class]);

        // PLACEHOLDER catalogue for development and staging, until the real product list arrives.
        if (app()->environment(['local', 'staging'])) {
            $this->call(DemoCatalogueSeeder::class);
        }

        // A local owner account for development only. Production staff are
        // created with `php artisan sarh:staff`.
        $seed = config('sarh.seed_owner');

        if (app()->environment('local') && filled($seed['password'])) {
            $owner = User::query()->firstOrCreate(
                ['email' => $seed['email']],
                ['name' => 'Local Owner', 'password' => $seed['password']],
            );

            $owner->syncRoles(['owner']);
        }
    }
}
