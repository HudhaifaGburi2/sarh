<?php

namespace App\Policies;

use App\Models\Page;
use App\Models\User;

/** Site pages: staff with pages.manage edit them; the site map fixes which exist. */
class PagePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('pages.manage');
    }

    public function view(User $user, ?Page $page = null): bool
    {
        return $user->can('pages.manage');
    }

    public function create(User $user): bool
    {
        return false;
    }

    public function update(User $user, ?Page $page = null): bool
    {
        return $user->can('pages.manage');
    }

    public function delete(User $user, ?Page $page = null): bool
    {
        return false;
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }
}
