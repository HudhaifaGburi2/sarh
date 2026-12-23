<?php

namespace App\Console\Commands;

use App\WhatsApp\RemindOfLoading;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('whatsapp:remind')]
#[Description('Reminds drivers who load tomorrow')]
class RemindOnWhatsApp extends Command
{
    public function handle(RemindOfLoading $run): int
    {
        $this->info($run().' told');

        return self::SUCCESS;
    }
}
