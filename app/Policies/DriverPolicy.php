<?php

namespace App\Policies;

use App\Models\User;

class DriverPolicy extends LogisticsPolicy
{
    /** ID numbers, address and document photos (RolesSeeder: drivers.private). */
    public function viewPrivate(User $user): bool
    {
        return $user->can('drivers.private');
    }
}
