<?php

namespace App\Settings;

use Spatie\LaravelSettings\Settings;

/** The WhatsApp bot for drivers and merchants, edited in the admin (Settings › WhatsApp bot). */
class BotSettings extends Settings
{
    /** Where a driver who wants a person is sent, E.164; null uses the sales number. */
    public ?string $support_phone_e164;

    /** When someone answers there, as the driver reads it; null says nothing about hours. */
    public ?string $support_hours;

    /** The bot's own number, E.164, for the link in the drivers' group; null links to the driver app. */
    public ?string $bot_phone_e164;

    /** Tell single drivers of a load that the group did not fill. */
    public bool $announce;

    /** Hours after opening before the first round, and between rounds. */
    public int $announce_after_hours;

    /** Drivers told in one round, for each free place. */
    public int $announce_per_place;

    /** Paid messages about new loads in a month, at most. */
    public int $announce_monthly_limit;

    /** Tell a merchant when a truck left, arrived and is delivered. */
    public bool $merchant_news;

    /** @var array<string, string> the "how to order" video of each language, a path on the disk of App\WhatsApp\GuideVideos */
    public array $guide_videos;

    public static function group(): string
    {
        return 'bot';
    }

    public function supportPhone(): ?string
    {
        return $this->person($this->support_phone_e164) ?? $this->salesPhone();
    }

    /** Where a merchant who wants a person is sent. */
    public function salesPhone(): ?string
    {
        return $this->person(app(SalesSettings::class)->whatsapp_number_e164);
    }

    /** Nobody answers on the bot's own number: a button to it would lead back to the bot. */
    private function person(?string $phone): ?string
    {
        return blank($phone) || $phone === $this->bot_phone_e164 ? null : $phone;
    }
}
