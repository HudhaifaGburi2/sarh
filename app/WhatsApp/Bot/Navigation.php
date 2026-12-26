<?php

namespace App\WhatsApp\Bot;

use App\WhatsApp\Incoming;

/**
 * The same two ways out of every question (ADR 0027): "Back" is the question before, "Main menu" leaves what was begun.
 * Both are buttons where WhatsApp has room, and always a word to write.
 */
final class Navigation
{
    /** What was begun and is dropped on the way to the main menu. What a driver has already sent is in their file and stays. */
    private const BEGUN = ['quote', 'factory', 'as', 'paper', 'fix'];

    /** @return array<string, string> the button or row back, as this step's own action */
    public static function back(string $id): array
    {
        return [$id => __('bot.buttons.back')];
    }

    /** @return array<string, string> */
    public static function home(): array
    {
        return ['home' => __('bot.buttons.home')];
    }

    public static function isBack(Incoming $incoming): bool
    {
        return self::says($incoming, 'back');
    }

    public static function isHome(Incoming $incoming): bool
    {
        return self::says($incoming, 'menu');
    }

    public static function leave(Chat $chat): void
    {
        foreach (self::BEGUN as $note) {
            if ($chat->get($note) !== null) {
                $chat->put($note, null);
            }
        }
    }

    /** In the language of the chat, and always in Arabic and English. */
    private static function says(Incoming $incoming, string $word): bool
    {
        return $incoming->type === 'text' && in_array($incoming->plain(), [
            ...(array) __("bot.words.{$word}"), ...(array) __("bot.words.{$word}", [], 'ar'), ...(array) __("bot.words.{$word}", [], 'en'),
        ], true);
    }
}
