<?php

namespace App\WhatsApp\Bot;

use App\WhatsApp\GuideVideos;
use App\WhatsApp\Incoming;
use App\WhatsApp\Reply;

/** "How to order" for clients (ADR 0033): a short video in their language, the same steps in words, and the way to the website. */
final class Guide implements Flow
{
    public function prefix(): string
    {
        return 'guide';
    }

    /** @return array<string, string> the button in the menu */
    public static function open(): array
    {
        return ['guide.order' => __('bot.buttons.guide')];
    }

    public function current(Chat $chat): ?Reply
    {
        return null;
    }

    public function input(Chat $chat, Incoming $incoming): Reply|false
    {
        // The guide is about buying, and a driver may mean something else.
        return $chat->isClient() && Navigation::says($incoming, 'guide') ? $this->show() : false;
    }

    public function button(Chat $chat, string $action, string $value): Reply
    {
        return $this->show();
    }

    private function show(): Reply
    {
        $video = GuideVideos::for(Language::spoken());

        // WhatsApp has no room for a link button beside the others, so the website stands in the text.
        $reply = Reply::text(implode("\n\n", array_filter([
            __('bot.guide.steps', ['button' => __('bot.buttons.quote')]),
            __('bot.guide.website')."\n".url('/'.app()->getLocale().'/products'),
            $video !== null && $video['language'] !== Language::spoken() ? __('bot.guide.in_english') : null,
        ])));

        return ($video === null ? $reply->branded() : $reply->withVideo($video['url']))
            ->buttons(['buy.quote' => __('bot.buttons.quote'), ...Language::button(), ...Navigation::home()]);
    }
}
