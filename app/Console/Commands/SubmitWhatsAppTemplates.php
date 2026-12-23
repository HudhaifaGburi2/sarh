<?php

namespace App\Console\Commands;

use App\WhatsApp\Cloud\CloudApi;
use App\WhatsApp\GatewayError;
use App\WhatsApp\Template;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('whatsapp:templates {--show : Only show them, send nothing}')]
#[Description('Sends the message templates of the bot and the sign-in code to Meta for approval, in Arabic and English')]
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

        foreach ($this->definitions() as [$template, $text]) {
            try {
                $answer = $send ? $api->submitTemplate($template) : $text;
            } catch (GatewayError $e) {
                // One that is already there is refused too: `whatsapp:check` shows its state.
                [$answer, $failed] = [$e->getMessage(), true];
            }

            $this->line("{$template['name']} ({$template['language']}, ".strtolower($template['category'])."): {$answer}");
        }

        return $failed ? self::FAILURE : self::SUCCESS;
    }

    /** @return list<array{0: array<string, mixed>, 1: string}> Meta's definition, and the text to show */
    private function definitions(): array
    {
        $all = [];

        foreach (['ar', 'en'] as $locale) {
            foreach (Template::cases() as $template) {
                $all[] = [$template->definition($locale), $template->body($locale)];
            }

            // Last: Meta writes this text itself, and may refuse it until the company is verified.
            $all[] = [[
                'name' => (string) config('sarh.phone_login.template'), 'language' => $locale, 'category' => 'AUTHENTICATION',
                'components' => [
                    ['type' => 'BODY', 'add_security_recommendation' => true],
                    ['type' => 'FOOTER', 'code_expiration_minutes' => (int) config('sarh.phone_login.minutes')],
                    ['type' => 'BUTTONS', 'buttons' => [['type' => 'OTP', 'otp_type' => 'COPY_CODE']]],
                ],
            ], 'the sign-in code, in Meta\'s own words'];
        }

        return $all;
    }
}
