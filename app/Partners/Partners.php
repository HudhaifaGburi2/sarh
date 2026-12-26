<?php

namespace App\Partners;

use App\Enums\OrganizationStatus;
use App\Enums\OrganizationType;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * Who may open which company's account. Every page and every press of a button asks here, so a
 * person who was taken off the list, or a company that was suspended, is out at once.
 */
final class Partners
{
    /** @return Collection<int, Organization> the companies this person works for */
    public static function of(User $user): Collection
    {
        return self::isKnown($user) ? self::query($user)->orderBy('organizations.id')->get() : new Collection;
    }

    /** The company, if this person may open it. */
    public static function find(?User $user, int $company): ?Organization
    {
        return $user && self::isKnown($user) ? self::query($user)->find($company) : null;
    }

    /** The same by the code in an address. The letter at its end is for people (OrganizationType::letter()). */
    public static function byCode(?User $user, string $code): ?Organization
    {
        return $user && self::isKnown($user) ? self::query($user)->firstWhere('public_id', substr($code, 0, -1)) : null;
    }

    /** Never our staff, nor someone who has not shown yet that the phone is theirs. Who came with Google has no phone that opens anything, and has told us one. */
    private static function isKnown(User $user): bool
    {
        return $user->isClient() && ($user->phone_e164 !== null ? $user->phone_verified_at !== null : $user->given_phone_e164 !== null);
    }

    /**
     * A merchant follows their requests while we still check the company. The others work with
     * our loads, so they wait for our approval.
     *
     * @return Builder<Organization>
     */
    private static function query(User $user): Builder
    {
        return Organization::query()
            ->whereHas('users', fn (Builder $member) => $member->whereKey($user->id))
            ->where(fn (Builder $any) => $any
                ->where('status', OrganizationStatus::Approved)
                ->orWhere(fn (Builder $new) => $new->where('type', OrganizationType::Merchant)->where('status', OrganizationStatus::Pending)));
    }
}
