<?php

namespace App\Console\Commands;

use App\Settings\BotSettings;
use App\WhatsApp\Cloud\CloudApi;
use App\WhatsApp\Cloud\Simulator;
use App\WhatsApp\GatewayError;
use App\WhatsApp\Template;
use Closure;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/** Asks Meta how far the set-up is, and says what comes next. Changes nothing, and never shows a secret. */
#[Signature('whatsapp:check')]
#[Description('Shows what is ready and what is missing between this server and WhatsApp')]
class CheckWhatsApp extends Command
{
    private bool $isReady;

    public function handle(CloudApi $api, BotSettings $settings): int
    {
        $this->isReady = true;
        $this->say(! Simulator::isOn(), 'Real WhatsApp is on', 'the simulator is on: empty SARH_WHATSAPP_GATEWAY and redeploy');
        $this->say((bool) config('sarh.features.whatsapp_bot'), 'The bot is switched on', 'set SARH_FEATURE_WHATSAPP_BOT=true and redeploy');

        foreach (['phone_number_id' => 'PHONE_NUMBER_ID', 'token' => 'API_TOKEN', 'business_account_id' => 'BUSINESS_ACCOUNT_ID', 'app_secret' => 'APP_SECRET', 'verify_token' => 'VERIFY_TOKEN'] as $key => $name) {
            $this->say(filled(config("sarh.whatsapp.{$key}")), "SARH_WHATSAPP_{$name} is set", 'it is empty');
        }

        if ($api->isReady()) {
            $this->check('The number', function () use ($api): void {
                $number = $api->number();
                $status = (string) ($number['status'] ?? 'unknown');
                $this->say($status === 'CONNECTED', 'The number '.($number['display_phone_number'] ?? '').' can send', "its status is {$status}: run php artisan whatsapp:register");
                $this->line('    Name: '.($number['verified_name'] ?? '-').' ('.($number['name_status'] ?? 'unknown').')');
            });
        }

        if ($api->isReady() && filled(config('sarh.whatsapp.business_account_id'))) {
            $this->check('Deliveries', function () use ($api): void {
                $url = route('webhooks.whatsapp');
                $addresses = $api->deliveryAddresses();
                $others = implode(', ', array_diff($addresses, [$url]));
                $this->say(in_array($url, $addresses, true), "Messages are delivered to {$url}", $others === '' ? 'run php artisan whatsapp:connect'
                    : "they go to {$others}. Only to move the bot here, run php artisan whatsapp:connect");
            });
            $this->check('Templates', fn () => $this->templates($api));
        }

        $this->say($settings->bot_phone_e164 !== null, "The bot's number is in the settings", 'type it in Admin › Settings › WhatsApp bot');
        $this->say($settings->supportPhone() !== null, 'Drivers can reach a person', 'type the number in Admin › Settings › WhatsApp bot');

        return $this->isReady ? self::SUCCESS : self::FAILURE;
    }

    private function templates(CloudApi $api): void
    {
        $status = collect($api->templates())->mapWithKeys(fn (array $template): array => ["{$template['name']} {$template['language']}" => $template['status']]);

        foreach ([...array_column(Template::cases(), 'value'), (string) config('sarh.phone_login.template')] as $name) {
            foreach (['ar', 'en'] as $locale) {
                $now = $status["{$name} {$locale}"] ?? 'not sent: run php artisan whatsapp:templates';
                $this->say($now === 'APPROVED', "Template {$name} ({$locale})", $now);
            }
        }
    }

    /** @param Closure(): mixed $question */
    private function check(string $what, Closure $question): void
    {
        try {
            $question();
        } catch (GatewayError $e) {
            $this->say(false, $what, $e->getMessage());
        }
    }

    private function say(bool $isRight, string $what, string $otherwise): void
    {
        $this->isReady = $this->isReady && $isRight;
        $this->line($isRight ? "  <info>ok</info>  {$what}" : "  <comment>--</comment>  {$what}: {$otherwise}");
    }
}
