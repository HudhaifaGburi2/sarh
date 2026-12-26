<?php

namespace App\Sso;

use App\Merchants\MerchantAccount;
use App\Models\LinkedIdentity;
use App\Models\Organization;
use App\Models\User;
use App\Support\Phone;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

/**
 * The phone of somebody who signed in without one (ADR 0031). Nobody has shown that it is theirs. A number we do not know yet is
 * kept as they typed it. One that we know may open somebody's requests or company, so it needs the code once.
 */
final class KeepPhone
{
    /**
     * @return bool false when it needs the code first
     *
     * @throws ValidationException
     */
    public function __invoke(User $user, string $phone): bool
    {
        $e164 = Phone::e164($phone) ?? throw ValidationException::withMessages(['phone' => __('account.errors.phone')]);

        // The answer says whether we know a number: nobody tries many.
        if (! RateLimiter::attempt("give-phone:{$user->id}", 10, fn (): bool => true, 3600)) {
            throw ValidationException::withMessages(['phone' => __('account.errors.too_many', ['seconds' => RateLimiter::availableIn("give-phone:{$user->id}")])]);
        }

        if (self::isKnown($e164)) {
            return false;
        }

        $user->forceFill(['given_phone_e164' => $e164])->save();

        return true;
    }

    /** They showed with a code that the phone is theirs: what they have goes to the account of that phone, one for both ways in. */
    public function join(User $given, User $proven): void
    {
        // An account with a phone of its own stays as it is.
        if ($given->is($proven) || $given->phone_e164 !== null || ! $given->isClient()) {
            return;
        }

        DB::transaction(function () use ($given, $proven): void {
            LinkedIdentity::query()->where('user_id', $given->id)->update(['user_id' => $proven->id]);

            foreach ($given->organizations()->get() as $company) {
                $company->users()->syncWithoutDetaching([$proven->id => ['role' => $company->getRelationValue('pivot')->role]]);
                $company->users()->detach($given->id);

                if ($company->contact_unproven) {
                    $company->sites()->where('contact_phone_e164', $company->contact_phone_e164)->update(['contact_phone_e164' => $proven->phone_e164]);
                    $company->forceFill(['contact_phone_e164' => $proven->phone_e164, 'contact_unproven' => false])->save();
                }
            }

            if ($proven->name === $proven->phone_e164) {
                $proven->update(['name' => $given->name]);
            }

            // What they did stays in the logs; nothing opens this one any more.
            $given->forceFill(['given_phone_e164' => null, 'remember_token' => null])->save();
        });
    }

    /** Somebody signs in with it, or a request or a company has it. */
    private static function isKnown(string $e164): bool
    {
        return User::query()->where('phone_e164', $e164)->exists()
            || Organization::query()->withContact($e164)->exists()
            || MerchantAccount::isExpected($e164);
    }
}
