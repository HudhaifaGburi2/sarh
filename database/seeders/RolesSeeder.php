<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Staff roles and their permissions. Safe to run more than once.
 *
 * catalogue.view: every staff role. catalogue.manage: owner, admin and editor.
 * quotes.view, quotes.manage: owner, admin and sales (editors never see customer details).
 * settings.manage: owner and admin. pages.manage (site pages and their blocks): owner, admin and editor.
 * operations.manage (server health, backups, Horizon): owner and admin.
 * logistics.view (drivers, companies, sites): owner, admin and sales. logistics.manage (approve
 * drivers, edit all of these) and drivers.private (ID numbers and document photos): owner and admin.
 */
class RolesSeeder extends Seeder
{
    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $permissions = [
            'catalogue.view' => ['owner', 'admin', 'sales', 'editor'],
            'catalogue.manage' => ['owner', 'admin', 'editor'],
            'quotes.view' => ['owner', 'admin', 'sales'],
            'quotes.manage' => ['owner', 'admin', 'sales'],
            'settings.manage' => ['owner', 'admin'],
            'pages.manage' => ['owner', 'admin', 'editor'],
            'operations.manage' => ['owner', 'admin'],
            'logistics.view' => ['owner', 'admin', 'sales'],
            'logistics.manage' => ['owner', 'admin'],
            'drivers.private' => ['owner', 'admin'],
        ];

        foreach (config('sarh.staff_roles') as $role) {
            Role::findOrCreate($role, 'web');
        }

        foreach ($permissions as $permission => $roles) {
            Permission::findOrCreate($permission, 'web');

            foreach ($roles as $role) {
                Role::findByName($role, 'web')->givePermissionTo($permission);
            }
        }
    }
}
