<?php

namespace App\PhoneLogin;

use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Meta's WhatsApp Cloud API with an approved authentication template. The code goes in the
 * text and again in the "copy code" button, as Meta requires.
 * https://developers.facebook.com/documentation/business-messaging/whatsapp/templates/authentication-templates/copy-code-button-authentication-templates/
 */
final class WhatsAppOtpChannel implements OtpChannel
{
    public function name(): string
    {
        return 'whatsapp';
    }

    public function isReady(): bool
    {
        return filled(config('sarh.phone_login.whatsapp.phone_number_id')) && filled(config('sarh.phone_login.whatsapp.token'));
    }

    public function send(string $phoneE164, string $code, string $locale): void
    {
        /** @var array{version: string, phone_number_id: string, token: string, template: string} $config */
        $config = config('sarh.phone_login.whatsapp');
        $parameters = [['type' => 'text', 'text' => $code]];

        try {
            $response = Http::withToken($config['token'])->timeout(10)
                ->post("https://graph.facebook.com/{$config['version']}/{$config['phone_number_id']}/messages", [
                    'messaging_product' => 'whatsapp',
                    'recipient_type' => 'individual',
                    'to' => $phoneE164,
                    'type' => 'template',
                    'template' => [
                        'name' => $config['template'],
                        'language' => ['code' => $locale],
                        'components' => [
                            ['type' => 'body', 'parameters' => $parameters],
                            ['type' => 'button', 'sub_type' => 'url', 'index' => '0', 'parameters' => $parameters],
                        ],
                    ],
                ]);
        } catch (Throwable $e) {
            throw new OtpNotSent('WhatsApp could not be reached.', previous: $e);
        }

        if ($response->failed()) {
            // Meta's own error code and text; the code and the phone stay out of it.
            throw new OtpNotSent('WhatsApp refused the message: '.$response->json('error.code').' '.$response->json('error.type'));
        }
    }
}
