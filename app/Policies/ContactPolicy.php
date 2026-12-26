<?php

namespace App\Policies;

use App\Models\User;

/** Who asked for a price: the same people as their requests, and only the owner and admins may delete them. */
class ContactPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('quotes.view');
    }

    public function view(User $user): bool
    {
        return $user->can('quotes.view');
    }

    /** They come from requests. */
    public function create(User $user): bool
    {
        return false;
    }

    public function update(User $user): bool
    {
        return $user->can('quotes.manage');
    }

    public function delete(User $user): bool
    {
        return $user->hasAnyRole(['owner', 'admin']);
    }

    public function deleteAny(User $user): bool
    {
        return $user->hasAnyRole(['owner', 'admin']);
    }
}
