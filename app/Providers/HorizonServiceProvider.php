<?php

namespace App\Providers;

use App\Models\User;
use Illuminate\Support\Facades\Gate;
use Laravel\Horizon\Horizon;
use Laravel\Horizon\HorizonApplicationServiceProvider;

/**
 * Horizon runs the queue (photo renditions, quotation e-mails). Its dashboard lives at
 * /admin/horizon for staff with operations.manage (owner, admin) who have set up
 * two-factor sign-in.
 */
class HorizonServiceProvider extends HorizonApplicationServiceProvider
{
    public function boot(): void
    {
        parent::boot();

        Horizon::routeMailNotificationsTo((string) config('sarh.ops_email'));
    }

    protected function gate(): void
    {
        Gate::define('viewHorizon', fn (?User $user = null): bool => $user !== null
            && $user->can('operations.manage')
            && filled($user->getAppAuthenticationSecret()));
    }
}
