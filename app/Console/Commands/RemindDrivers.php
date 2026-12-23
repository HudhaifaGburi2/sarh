<?php

namespace App\Console\Commands;

use App\Drivers\RemindOfPapers;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('drivers:remind')]
#[Description('Tells drivers whose papers run out within 30, 14 and 3 days')]
class RemindDrivers extends Command
{
    public function handle(RemindOfPapers $remind): int
    {
        $this->info($remind().' papers close to their end.');

        return self::SUCCESS;
    }
}
