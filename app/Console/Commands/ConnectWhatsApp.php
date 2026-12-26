<?php

namespace App\Console\Commands;

use App\WhatsApp\Cloud\CloudApi;
use App\WhatsApp\Cloud\Simulator;
use App\WhatsApp\GatewayError;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Subscribes our account to the app's webhook and points it at this server, whatever address the
 * app itself has. Safe to run again. Asks before it takes them from another server.
 */
#[Signature('whatsapp:connect')]
#[Description("Tells Meta to deliver the drivers' messages to this server")]
class ConnectWhatsApp extends Command
{
    public function handle(CloudApi $api): int
    {
        $missing = array_keys(array_filter([
            'SARH_FEATURE_WHATSAPP_BOT' => ! config('sarh.features.whatsapp_bot'),
            'SARH_WHATSAPP_PHONE_NUMBER_ID' => blank(config('sarh.whatsapp.phone_number_id')),
            'SARH_WHATSAPP_API_TOKEN' => blank(config('sarh.whatsapp.token')),
            'SARH_WHATSAPP_APP_SECRET' => blank(config('sarh.whatsapp.app_secret')),
            'SARH_WHATSAPP_VERIFY_TOKEN' => blank(config('sarh.whatsapp.verify_token')),
            'SARH_WHATSAPP_BUSINESS_ACCOUNT_ID' => blank(config('sarh.whatsapp.business_account_id')),
        ]));

        if ($missing !== []) {
            $this->error('Set these first, then redeploy: '.implode(', ', $missing));

            return self::FAILURE;
        }

        if (Simulator::isOn()) {
            $this->error('The simulator is on, so nobody would get an answer. Empty SARH_WHATSAPP_GATEWAY and redeploy first.');

            return self::FAILURE;
        }

        $url = route('webhooks.whatsapp');

        try {
            // One number delivers to one server: on the test site this would silence the live bot.
            foreach (array_diff($api->deliveryAddresses(), [$url]) as $other) {
                if (! $this->confirm("Messages now go to {$other}. That server will hear nothing more. Move them to {$url}?")) {
                    $this->warn('Nothing was changed.');

                    return self::FAILURE;
                }
            }

            $api->subscribe($url, (string) config('sarh.whatsapp.verify_token'));
        } catch (GatewayError $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $this->info("Messages are delivered to {$url}");

        return self::SUCCESS;
    }
}
