<?php

namespace App\Policies;

use App\Models\User;

/**
 * Companies, sites and drivers: owner, admin and sales can look, owner and admin can change
 * (RolesSeeder: logistics.view, logistics.manage).
 */
abstract class LogisticsPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('logistics.view');
    }

    public function view(User $user): bool
    {
        return $user->can('logistics.view');
    }

    public function create(User $user): bool
    {
        return $user->can('logistics.manage');
    }

    public function update(User $user): bool
    {
        return $user->can('logistics.manage');
    }

    public function delete(User $user): bool
    {
        return $user->can('logistics.manage');
    }

    public function restore(User $user): bool
    {
        return $user->can('logistics.manage');
    }
}
