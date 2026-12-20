<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Staff roles. Permissions per resource are added with the admin resources in step 3.
 * Safe to run more than once.
 */
class RolesSeeder extends Seeder
{
    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        foreach (config('sarh.staff_roles') as $role) {
            Role::findOrCreate($role, 'web');
        }
    }
}
