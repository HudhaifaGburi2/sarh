<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Filament\Auth\MultiFactor\MultiFactorChallenge;
use Filament\Facades\Filament;
use Illuminate\Http\Request;

/**
 * Two-factor sign-in is required for owner and admin, optional for sales and editor.
 * Filament evaluates "required" once at route registration (no user yet), so the
 * panel marks it required for everyone and this middleware decides per role.
 */
class EnsureStaffTwoFactor
{
    public function handle(Request $request, Closure $next): mixed
    {
        $user = Filament::auth()->user();

        if (! $user instanceof User
            || ! $user->mustUseTwoFactor()
            || MultiFactorChallenge::make()->hasEnabledProviders($user)) {
            return $next($request);
        }

        return redirect()->guest(Filament::getSetUpRequiredMultiFactorAuthenticationUrl());
    }
}
