<?php

namespace App\Console\Commands;

use App\WhatsApp\Cloud\CloudApi;
use App\WhatsApp\GatewayError;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

use function Laravel\Prompts\password;

/** A new number cannot send until it is registered, and no screen of Meta does it. Ten tries in 72 hours. */
#[Signature('whatsapp:register')]
#[Description('Opens our WhatsApp number for sending, once, with a PIN of six digits')]
class RegisterWhatsAppNumber extends Command
{
    public function handle(CloudApi $api): int
    {
        if (! $api->isReady()) {
            $this->error('Set SARH_WHATSAPP_PHONE_NUMBER_ID and SARH_WHATSAPP_API_TOKEN first, then redeploy.');

            return self::FAILURE;
        }

        $pin = password('Six digits. If the number already has a two-step verification PIN, type that one. Keep it with the passwords.',
            validate: fn (string $value): ?string => preg_match('/^[0-9]{6}$/', $value) ? null : 'Exactly six digits, 0 to 9.');

        try {
            $api->register($pin);
        } catch (GatewayError $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $this->info('The number can send. Next: php artisan whatsapp:connect');

        return self::SUCCESS;
    }
}
