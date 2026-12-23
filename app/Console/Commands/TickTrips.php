<?php

namespace App\Console\Commands;

use App\Shipments\Papers\TripPapers;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('trips:tick')]
#[Description('Hands a photo whose reading was lost to a person')]
class TickTrips extends Command
{
    public function handle(TripPapers $papers): int
    {
        $papers->rescueLost();

        return self::SUCCESS;
    }
}
