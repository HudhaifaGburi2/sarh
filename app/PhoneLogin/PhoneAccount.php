<?php

namespace App\PhoneLogin;

use App\Models\User;

/** The account of a phone whose owner has proved it is theirs: with a code, or by writing from it on WhatsApp. */
final class PhoneAccount
{
    /**
     * @param  string|null  $locale  of a new account, if not the one of now
     * @return User|null null for staff and suspended accounts: a phone never opens those
     */
    public static function open(string $e164, ?string $locale = null): ?User
    {
        $user = User::query()->firstOrCreate(['phone_e164' => $e164], ['name' => $e164, 'locale' => $locale ?? app()->getLocale()]);

        if (! $user->isPhoneUser()) {
            return null;
        }

        if (! $user->phone_verified_at) {
            $user->forceFill(['phone_verified_at' => now()])->save();
        }

        return $user;
    }
}
