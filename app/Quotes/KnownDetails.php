<?php

namespace App\Quotes;

use App\Enums\OrganizationStatus;
use App\Enums\OrganizationType;
use App\Models\Organization;
use App\Models\User;
use App\Support\DialCodes;

/**
 * What we know already of who is signed in, for the request form (ADR 0025). Only what is in their own account: the number may be
 * one that they typed after Google and nobody has proven (ADR 0031), so nothing is ever looked up by it.
 */
final class KnownDetails
{
    /** @return array{name: string, company: string, country: string, phoneCountry: string, phone: string} */
    public static function of(User $user): array
    {
        $company = $user->organizations()->where('status', '!=', OrganizationStatus::Suspended)->orderBy('organizations.id')->get()
            // They ask for a quotation as the buyer, when they have a company of that kind.
            ->sortByDesc(fn (Organization $company): bool => $company->type === OrganizationType::Merchant)->first();
        $phone = $user->contactPhone();
        [$phoneCountry, $number] = $phone === null ? ['', ''] : DialCodes::split($phone);
        // Who signed in with a phone alone is called by it until we know a name.
        $name = $user->name === $phone ? (string) ($company?->contact_phone_e164 === $phone ? $company->contact_name : '') : $user->name;

        return ['name' => $name, 'company' => (string) $company?->name, 'country' => $company->country_iso3 ?? $phoneCountry, 'phoneCountry' => $phoneCountry, 'phone' => $number];
    }
}
