<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call(RolesSeeder::class);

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
