<?php

namespace App\Console\Commands;

use App\WhatsApp\AnnounceLoads;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('whatsapp:loads')]
#[Description('Tells suitable drivers of loads that still have places')]
class AnnounceLoadsOnWhatsApp extends Command
{
    public function handle(AnnounceLoads $run): int
    {
        $this->info($run().' told');

        return self::SUCCESS;
    }
}
