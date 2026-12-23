<?php

namespace App\Settings;

use Spatie\LaravelSettings\Settings;

/** The WhatsApp bot for drivers, edited in the admin (Settings › WhatsApp bot). */
class BotSettings extends Settings
{
    /** Where a driver who wants a person is sent, E.164; null uses the sales number. */
    public ?string $support_phone_e164;

    /** When someone answers there, as the driver reads it; null says nothing about hours. */
    public ?string $support_hours;

    public static function group(): string
    {
        return 'bot';
    }

    public function supportPhone(): ?string
    {
        return $this->support_phone_e164 ?: (app(SalesSettings::class)->whatsapp_number_e164 ?: null);
    }
}
