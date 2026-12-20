<?php

namespace App\Policies;

use App\Models\QuoteRequest;
use App\Models\User;

/**
 * Quotation requests hold customer details: owner, admin and sales only (RolesSeeder:
 * quotes.view, quotes.manage). They come from the public form, never from the admin, and
 * only the owner and admins may delete them.
 */
class QuoteRequestPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('quotes.view');
    }

    public function view(User $user, ?QuoteRequest $quote = null): bool
    {
        return $user->can('quotes.view');
    }

    public function create(User $user): bool
    {
        return false;
    }

    public function update(User $user, ?QuoteRequest $quote = null): bool
    {
        return $user->can('quotes.manage');
    }

    public function delete(User $user, ?QuoteRequest $quote = null): bool
    {
        return $user->hasAnyRole(['owner', 'admin']);
    }

    public function deleteAny(User $user): bool
    {
        return $user->hasAnyRole(['owner', 'admin']);
    }
}
