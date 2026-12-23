<?php

namespace App\WhatsApp\Bot;

use App\Settings\BotSettings;
use App\Settings\SalesSettings;
use App\Support\WhatsApp;
use App\WhatsApp\Reply;

/** The way to a person: the company's own WhatsApp Business number. */
final class Help
{
    /** @param string $why a key of bot.help */
    public static function person(Chat $chat, string $why = 'asked'): Reply
    {
        $settings = app(BotSettings::class);
        $chat->conversation->update(['needs_person_at' => now()]);
        $hours = filled($settings->support_hours) ? "\n".__('bot.help.hours', ['hours' => $settings->support_hours]) : '';
        // A merchant talks to sales, a driver to whoever looks after the drivers.
        $isMerchant = $chat->isMerchant();
        $phone = $isMerchant ? (app(SalesSettings::class)->whatsapp_number_e164 ?: $settings->supportPhone()) : $settings->supportPhone();

        // Without a number the request still shows in the admin's list of chats.
        return $phone === null
            ? Reply::text(__("bot.help.{$why}").' '.__('bot.help.no_number').$hours)
            : Reply::text(__("bot.help.{$why}").' '.__('bot.help.tap').$hours)->link(__('bot.help.open'), WhatsApp::to($phone, __($isMerchant ? 'bot.help.merchant_message' : 'bot.help.message')));
    }
}
