<?php

namespace App\Partners;

use App\Enums\OrganizationType;
use App\Models\Organization;
use App\Models\User;
use App\Support\WhatsApp;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Staff open a company's account to a person. They sign in with this phone and a code, so
 * nothing secret is in the invitation.
 */
final class InvitePerson
{
    /** @throws ValidationException for a phone that belongs to our staff or to a suspended account */
    public function __invoke(Organization $company, string $phoneE164, string $name, User $by): User
    {
        return DB::transaction(function () use ($company, $phoneE164, $name, $by): User {
            $person = User::query()->firstOrCreate(['phone_e164' => $phoneE164], ['name' => $name, 'locale' => 'ar']);

            if (! $person->isPhoneUser()) {
                throw ValidationException::withMessages(['phone_e164' => __('partners.people.not_possible')]);
            }
            // Signed in before, but we never knew the name.
            if ($person->name === $person->phone_e164) {
                $person->update(['name' => $name]);
            }

            if ($company->users()->syncWithoutDetaching([$person->id])['attached'] !== []) {
                activity('partners')->performedOn($company)->causedBy($by)->withProperties(['person' => $person->id])->event('invited')->log('invited');
            }

            return $person;
        });
    }

    public function remove(Organization $company, User $person, User $by): void
    {
        DB::transaction(function () use ($company, $person, $by): void {
            if ($company->users()->detach($person) === 0) {
                return;
            }
            // A merchant's contact phone opens the account by itself (MerchantAccount): it would let them in again.
            $isContact = $company->type === OrganizationType::Merchant && $company->contact_phone_e164 === $person->phone_e164;
            $isContact && $company->update(['contact_phone_e164' => null]);
            activity('partners')->performedOn($company)->causedBy($by)->withProperties(['person' => $person->id, ...$isContact ? ['contact_phone_e164' => $person->phone_e164] : []])->event('removed')->log('removed');
        });
    }

    /** Opens WhatsApp with the invitation written, for staff to send themselves. */
    public static function message(Organization $company, User $person): string
    {
        return WhatsApp::to((string) $person->phone_e164, __('partners.people.message', [
            'name' => $person->name, 'company' => $company->name, 'url' => url('/ar/account'),
        ], 'ar'));
    }
}
