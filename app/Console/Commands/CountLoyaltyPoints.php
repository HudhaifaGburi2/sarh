<?php

namespace App\Console\Commands;

use App\Enums\ShipmentStatus;
use App\Loyalty\AwardTrip;
use App\Models\LoyaltyEntry;
use App\Models\Shipment;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/** Trips closed before the program was built, or while the queue was down. */
#[Signature('loyalty:count')]
#[Description('Count the points of closed trips that have none yet')]
class CountLoyaltyPoints extends Command
{
    public function handle(AwardTrip $award): int
    {
        $trips = Shipment::query()->where('status', ShipmentStatus::Closed)->whereNotNull('driver_id')
            ->whereNotExists(LoyaltyEntry::query()->select('id')->whereColumn('shipment_id', 'shipments.id')->toBase());

        $trips->lazyById(200)->each(fn (Shipment $trip) => rescue(fn () => $award($trip)));

        return self::SUCCESS;
    }
}
