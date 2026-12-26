<?php

namespace App\Sso;

use App\Models\LinkedIdentity;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Laravel\Socialite\Contracts\User as Theirs;

/**
 * Signs somebody in whom Google, say, knows (ADR 0031). It proves who they are there and nothing about a phone, so it opens
 * no account that a phone opens, and never one of our staff, whatever its e-mail address is.
 */
final class SsoLogin
{
    /** @return User|null null for an account that we suspended */
    public function __invoke(Provider $provider, Theirs $theirs): ?User
    {
        $user = DB::transaction(function () use ($provider, $theirs): User {
            $key = ['provider' => $provider, 'subject' => (string) $theirs->getId()];
            $identity = LinkedIdentity::query()->where($key)->lockForUpdate()->first();

            if ($identity) {
                $identity->update(['email' => $theirs->getEmail()]);

                return $identity->user;
            }

            $user = User::query()->create(['name' => mb_substr($theirs->getName() ?: __('account.no_name'), 0, 120), 'locale' => app()->getLocale()]);
            LinkedIdentity::query()->create([...$key, 'user_id' => $user->id, 'email' => $theirs->getEmail()]);

            return $user;
        }, attempts: 3);

        if (! $user->isClient()) {
            return null;
        }

        $user->forceFill(['last_login_at' => now(), 'locale' => app()->getLocale()])->save();
        Auth::guard('web')->login($user, remember: true);
        request()->hasSession() && request()->session()->regenerate();

        return $user;
    }
}
