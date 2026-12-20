<?php

namespace App\Policies;

use App\Models\User;

/**
 * Catalogue records: every staff role can look, owner, admin and editor can change.
 * Permissions come from RolesSeeder (catalogue.view, catalogue.manage).
 */
abstract class CataloguePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('catalogue.view');
    }

    public function view(User $user): bool
    {
        return $user->can('catalogue.view');
    }

    public function create(User $user): bool
    {
        return $user->can('catalogue.manage');
    }

    public function update(User $user): bool
    {
        return $user->can('catalogue.manage');
    }

    public function delete(User $user): bool
    {
        return $user->can('catalogue.manage');
    }

    public function deleteAny(User $user): bool
    {
        return $user->can('catalogue.manage');
    }

    public function restore(User $user): bool
    {
        return $user->can('catalogue.manage');
    }

    public function restoreAny(User $user): bool
    {
        return $user->can('catalogue.manage');
    }

    public function forceDelete(User $user): bool
    {
        return $user->hasAnyRole(['owner', 'admin']);
    }

    public function forceDeleteAny(User $user): bool
    {
        return $user->hasAnyRole(['owner', 'admin']);
    }

    public function reorder(User $user): bool
    {
        return $user->can('catalogue.manage');
    }
}
