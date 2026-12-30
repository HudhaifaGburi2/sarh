<?php

namespace App\Merchants;

use App\Enums\OrganizationType;
use App\Enums\QuoteStatus;
use App\Models\Organization;
use App\Models\QuoteRequest;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/**
 * A merchant's account. Nothing is created from a typed phone number: only after the owner
 * confirms the code do the requests sent from that phone become theirs, and the company
 * named in the latest one becomes their (pending) company.
 */
final class MerchantAccount
{
    /** Attaches the requests sent from this confirmed phone. Safe to call on every visit. */
    public static function claim(User $user): ?Organization
    {
        if ($user->phone_verified_at === null) {
            return null;
        }

        return DB::transaction(function () use ($user): ?Organization {
            // One visit at a time per user, so two tabs never create two companies.
            User::query()->whereKey($user->id)->lockForUpdate()->first();

            $company = $user->organizations()->where('type', OrganizationType::Merchant)->oldest('organizations.id')->first()
                ?? self::companyWithTheirPhone($user);
            $unclaimed = QuoteRequest::query()->genuine()->whereNull('organization_id')->where('phone_e164', $user->phone_e164);
            $latest = (clone $unclaimed)->latest('id')->first();

            if (! $latest) {
                return $company;
            }

            if (! $company) {
                $company = Organization::query()->create([
                    'type' => OrganizationType::Merchant,
                    'name' => $latest->company,
                    'country_iso3' => $latest->country_iso3,
                    'contact_name' => $latest->customer_name,
                    'contact_phone_e164' => $user->phone_e164,
                ]);
                $company->users()->attach($user, ['role' => 'manager']);

                // The account began with the phone alone: the request says who they are and which language they read.
                if ($user->name === $user->phone_e164) {
                    $user->update(['name' => $latest->customer_name, 'locale' => $latest->locale ?: $user->locale]);
                }
            }

            $unclaimed->update(['organization_id' => $company->id]);

            return $company;
        });
    }

    /**
     * This phone has something waiting that claim() would give it: a request sent from it, a company
     * that names it, or an invitation nobody has used. Looking creates nothing.
     */
    public static function isExpected(string $phoneE164): bool
    {
        return QuoteRequest::query()->genuine()->whereNull('organization_id')->where('phone_e164', $phoneE164)->exists()
            || Organization::query()->where('type', OrganizationType::Merchant)->withContact($phoneE164)->whereDoesntHave('users')->exists()
            || User::query()->where('phone_e164', $phoneE164)->whereNull('phone_verified_at')->whereHas('organizations', fn ($company) => $company->where('type', OrganizationType::Merchant))->exists();
    }

    /** Staff made the company first, with this phone as its contact: the owner of the phone is that contact. */
    private static function companyWithTheirPhone(User $user): ?Organization
    {
        $company = Organization::query()->where('type', OrganizationType::Merchant)->withContact((string) $user->phone_e164)->oldest('id')->first();
        $company?->users()->attach($user, ['role' => 'manager']);

        return $company;
    }

    /** One of the company's own requests, whoever types its number. */
    public static function request(Organization $company, string $reference): ?QuoteRequest
    {
        return $company->quoteRequests()->where('status', '!=', QuoteStatus::Spam)->where('reference', $reference)->first();
    }

    /** @return Collection<int, QuoteRequest> the company's requests, newest first */
    public static function requests(Organization $company): Collection
    {
        return $company->quoteRequests()->where('status', '!=', QuoteStatus::Spam)->with(['product', 'latestOffer'])->latest('id')->limit(50)->get();
    }
}
