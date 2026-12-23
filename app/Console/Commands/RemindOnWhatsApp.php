<?php

namespace App\Console\Commands;

use App\WhatsApp\RemindDrivers;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('whatsapp:remind')]
#[Description('Reminds drivers who load tomorrow or owe a paper of their trip')]
class RemindOnWhatsApp extends Command
{
    public function handle(RemindDrivers $run): int
    {
        $this->info($run().' told');

        return self::SUCCESS;
    }
}
