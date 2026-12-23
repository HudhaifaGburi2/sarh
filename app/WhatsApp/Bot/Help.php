<?php

namespace App\WhatsApp\Bot;

use App\Settings\BotSettings;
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
        $phone = $isMerchant ? ($settings->salesPhone() ?? $settings->supportPhone()) : $settings->supportPhone();

        // Merchants are not all from Iraq: they read the plain Arabic of the website.
        $say = fn (string $key): string => __($isMerchant && trans()->has("bot.help.buyer.{$key}") ? "bot.help.buyer.{$key}" : "bot.help.{$key}");

        // Without a number the request still shows in the admin's list of chats.
        return $phone === null
            ? Reply::text($say($why).' '.$say('no_number').$hours)
            : Reply::text($say($why).' '.$say('tap').$hours)->link($say('open'), WhatsApp::to($phone, __($isMerchant ? 'bot.help.merchant_message' : 'bot.help.message')));
    }
}
