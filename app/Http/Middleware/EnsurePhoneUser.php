<?php

namespace App\Http\Middleware;

use App\Models\User;
use App\PhoneLogin\PhoneLogin;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The driver app's API is for phone accounts. Staff signed in to the admin in the same
 * browser count as signed out here; a suspended account is signed out, and so is a sign-in
 * older than a month.
 */
class EnsurePhoneUser
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user instanceof User && $user->suspended_at !== null) {
            PhoneLogin::signOut();

            return response()->json(['message' => __('account.errors.not_allowed')], 403);
        }

        abort_unless($user instanceof User && $user->isPhoneUser(), 401);

        // Once a month a new code, however often the app is opened in between.
        if ($user->last_login_at?->lt(now()->subDays((int) config('sarh.phone_login.days')))) {
            PhoneLogin::signOut();
            abort(401);
        }

        return $next($request);
    }
}
