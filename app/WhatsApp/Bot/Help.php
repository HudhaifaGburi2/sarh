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
        // A client talks to sales, a driver to whoever looks after the drivers.
        $isClient = $chat->isClient();
        $phone = $isClient ? ($settings->salesPhone() ?? $settings->supportPhone()) : $settings->supportPhone();

        // Clients are spoken to as a company.
        $say = fn (string $key): string => __($isClient && trans()->has("bot.help.buyer.{$key}") ? "bot.help.buyer.{$key}" : "bot.help.{$key}");

        // This message holds no other button, so the way back is a word.
        $back = "\n\n".$say('menu');

        // Without a number the request still shows in the admin's list of chats.
        return $phone === null
            ? Reply::text($say($why).' '.$say('no_number').$hours.$back)
            : Reply::text($say($why).' '.$say('tap').$hours.$back)->link($say('open'), WhatsApp::to($phone, __($isClient ? 'bot.help.merchant_message' : 'bot.help.message')));
    }
}
