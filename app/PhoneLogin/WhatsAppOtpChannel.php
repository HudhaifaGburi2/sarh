<?php

namespace App\PhoneLogin;

use App\WhatsApp\Cloud\Simulator;
use App\WhatsApp\Gateway;
use App\WhatsApp\GatewayError;
use App\WhatsApp\Recipient;

/**
 * The code in an approved WhatsApp authentication template: in the text, and again in the
 * "copy code" button, as Meta requires.
 * https://developers.facebook.com/documentation/business-messaging/whatsapp/templates/authentication-templates/copy-code-button-authentication-templates/
 */
final class WhatsAppOtpChannel implements OtpChannel
{
    public function __construct(private readonly Gateway $gateway) {}

    public function name(): string
    {
        return 'whatsapp';
    }

    public function isReady(): bool
    {
        // The simulator shows the bot's chats, not codes: use the "log" channel beside it.
        return ! Simulator::isOn() && $this->gateway->isReady();
    }

    public function send(string $phoneE164, string $code, string $locale): void
    {
        $parameters = [['type' => 'text', 'text' => $code]];

        try {
            $this->gateway->send(new Recipient($phoneE164), [
                'type' => 'template',
                'template' => [
                    'name' => config('sarh.phone_login.template'),
                    'language' => ['code' => $locale],
                    'components' => [
                        ['type' => 'body', 'parameters' => $parameters],
                        ['type' => 'button', 'sub_type' => 'url', 'index' => '0', 'parameters' => $parameters],
                    ],
                ],
            ]);
        } catch (GatewayError $e) {
            throw new OtpNotSent($e->getMessage(), previous: $e);
        }
    }
}
