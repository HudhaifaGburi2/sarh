<?php

namespace App\Console\Commands;

use App\WhatsApp\Cloud\CloudApi;
use App\WhatsApp\GatewayError;
use App\WhatsApp\Template;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('whatsapp:templates {--show : Only show them, send nothing}')]
#[Description("Sends the bot's message templates to Meta for approval, in Arabic and English")]
class SubmitWhatsAppTemplates extends Command
{
    public function handle(CloudApi $api): int
    {
        $send = ! $this->option('show');

        if ($send && (! $api->isReady() || blank(config('sarh.whatsapp.business_account_id')))) {
            $this->error('Set SARH_WHATSAPP_PHONE_NUMBER_ID, SARH_WHATSAPP_API_TOKEN and SARH_WHATSAPP_BUSINESS_ACCOUNT_ID first.');

            return self::FAILURE;
        }

        $failed = false;

        foreach (Template::cases() as $template) {
            foreach (['ar', 'en'] as $locale) {
                try {
                    $answer = $send ? $api->submitTemplate($template->definition($locale)) : $template->body($locale);
                } catch (GatewayError $e) {
                    // One that is already there is refused too; Meta's screen shows its state.
                    [$answer, $failed] = [$e->getMessage(), true];
                }

                $this->line("{$template->value} ({$locale}, {$template->category()}): {$answer}");
            }
        }

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
