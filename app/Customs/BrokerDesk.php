<?php

namespace App\Customs;

use App\Enums\ClearanceStatus;
use App\Models\CustomsClearance;
use App\Models\Organization;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/** What a customs broker sees: the files given to it, never another's, and never what we paid before. */
final class BrokerDesk
{
    private const RELATIONS = [...Declaration::RELATIONS, ...Pack::RELATIONS];

    /** @return Collection<int, CustomsClearance> those with something to do: trucks that stand at the border first */
    public static function open(Organization $broker): Collection
    {
        return self::of($broker)->open()->with(self::RELATIONS)->get()
            ->sortBy(fn (CustomsClearance $clearance): array => [-$clearance->shipment->status->rank(), $clearance->id])->values();
    }

    /** @return Collection<int, CustomsClearance> the last ones */
    public static function done(Organization $broker): Collection
    {
        return self::of($broker)->where('status', ClearanceStatus::Cleared)->with(self::RELATIONS)->latest('cleared_at')->limit(50)->get();
    }

    public static function find(Organization $broker, int $clearance): ?CustomsClearance
    {
        return self::of($broker)->where('status', '!=', ClearanceStatus::Cancelled)->with(self::RELATIONS)->find($clearance);
    }

    /** By the code in an address. */
    public static function byCode(Organization $broker, string $code): ?CustomsClearance
    {
        return ($id = self::of($broker)->where('public_id', $code)->value('id')) ? self::find($broker, $id) : null;
    }

    /** @return Builder<CustomsClearance> */
    private static function of(Organization $broker): Builder
    {
        return CustomsClearance::query()->where('broker_id', $broker->id);
    }
}
