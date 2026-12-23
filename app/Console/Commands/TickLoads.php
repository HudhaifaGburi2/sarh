<?php

namespace App\Console\Commands;

use App\Loads\RunLoad;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('loads:tick')]
#[Description('Opens and closes loads on time, and passes on places no waiting driver answered for')]
class TickLoads extends Command
{
    public function handle(RunLoad $run): int
    {
        $run->tick();

        return self::SUCCESS;
    }
}
