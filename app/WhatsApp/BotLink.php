<?php

namespace App\WhatsApp;

use App\Loads\AppLink;
use App\Loads\GroupLink;
use App\Models\Load;
use App\Settings\BotSettings;
use App\Support\WhatsApp;

/** One tap in the drivers' group opens our chat with "I want load 125" written. The driver begins, so it costs only a reply. */
final class BotLink implements GroupLink
{
    public function __construct(private readonly BotSettings $settings, private readonly AppLink $app) {}

    public function to(Load $load, string $locale): string
    {
        $bot = config('sarh.features.whatsapp_bot') ? $this->settings->bot_phone_e164 : null;

        return $bot ? WhatsApp::to($bot, __('bot.loads.want', ['number' => $load->id], $locale)) : $this->app->to($load, $locale);
    }
}
