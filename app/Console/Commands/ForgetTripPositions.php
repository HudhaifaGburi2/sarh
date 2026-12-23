<?php

namespace App\Console\Commands;

use App\Shipments\RecordPosition;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('trips:forget')]
#[Description('Deletes where trucks were, 90 days after their trip')]
class ForgetTripPositions extends Command
{
    public function handle(): int
    {
        $this->components->info(RecordPosition::forget().' positions deleted.');

        return self::SUCCESS;
    }
}
