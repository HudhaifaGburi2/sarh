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
        $phone = $settings->supportPhone();

        // Without a number the request still shows in the admin's list of chats.
        return $phone === null
            ? Reply::text(__("bot.help.{$why}").' '.__('bot.help.no_number').$hours)
            : Reply::text(__("bot.help.{$why}").' '.__('bot.help.tap').$hours)->link(__('bot.help.open'), WhatsApp::to($phone, __('bot.help.message')));
    }
}
