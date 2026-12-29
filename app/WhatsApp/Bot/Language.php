<?php

namespace App\WhatsApp\Bot;

use App\Models\WhatsAppConversation;
use App\Support\Locales;
use App\WhatsApp\Incoming;
use App\WhatsApp\Reply;
use Closure;
use Normalizer;

/**
 * The language of a chat (ADR 0022, ADR 0023, ADR 0034). WhatsApp does not tell us the language of the phone, so it is, in this
 * order: what they chose or wrote in here, the language of their account, and the country of their number.
 *
 * Arabic and English are the languages of the whole system. The others are only for what a buyer reads in the bot: their
 * texts are in lang/{code}, and what is missing there is said in English, or for Kurdish in Arabic.
 */
final class Language
{
    /** In the order of the list, by what Iraq sells to those who read them (ADR 0023): how each calls itself, and its name in English. A list holds ten: see offered(). */
    public const ALL = [
        'en' => ['English', 'English'],
        'ar' => ['العربية', 'Arabic'],
        'hi' => ['हिन्दी', 'Hindi'],
        'tr' => ['Türkçe', 'Turkish'],
        'zh' => ['中文', 'Chinese'],
        'vi' => ['Tiếng Việt', 'Vietnamese'],
        'bn' => ['বাংলা', 'Bengali'],
        'ru' => ['Русский', 'Russian'],
        'fr' => ['Français', 'French'],
        'th' => ['ไทย', 'Thai'],
        'ckb' => ['کوردی', 'Kurdish'],
    ];

    /** What is said where a language has no text of its own: drivers and factories of Kurdistan have their papers in Arabic, not in English. */
    private const INSTEAD = ['ckb' => 'ar'];

    /** Countries where the first message is in Arabic. Everyone else is greeted in English and can choose. */
    private const ARABIC = ['IQ', 'SY', 'JO', 'LB', 'PS', 'KW', 'SA', 'AE', 'QA', 'BH', 'OM', 'YE', 'EG', 'SD', 'LY', 'TN', 'DZ', 'MA', 'MR', 'SO', 'DJ', 'KM'];

    /**
     * What only people who write the language use: two letters of its own alphabet, or common words. "hi", "ok" and names
     * of products say nothing: people who write Arabic type them too. English is last, because "can" is also a Turkish name.
     */
    private const SIGNS = [
        // Before Arabic, whose alphabet it shares: letters that only Kurdish has here, and its greeting without them.
        'ckb' => '/[ەێۆڕڵ]|(?<!\p{L})سلاو(?!\p{L})/u',
        'ar' => '/(?:(?=\p{L})\p{Arabic}){2}/u',
        // Japanese also uses Chinese signs, but never without its own.
        'zh' => '/^(?!.*[\p{Hiragana}\p{Katakana}]).*\p{Han}{2}/us',
        'hi' => '/\p{Devanagari}{2}/u',
        'bn' => '/\p{Bengali}{2}/u',
        'th' => '/\p{Thai}{2}/u',
        'ru' => '/\p{Cyrillic}{2}/u',
        'vi' => '/\b(xin chào|chào|báo giá|giá|cần|muốn|cảm ơn|tôi|nhựa đường|lưu huỳnh)\b/iu',
        'tr' => '/\b(merhaba|selam|günaydın|fiyat\w*|teklif\w*|istiyor\w*|lazım|için|nasıl|lütfen|teşekkür\w*|bitüm|kükürt)\b/iu',
        'fr' => '/\b(bonjour|bonsoir|prix|devis|nous|vous|je|besoin|cherch\w*|acheter|soufre)\b/iu',
        'en' => '/\b(the|i|we|you|your|is|are|am|do|does|can|could|need|want|would|like|please|thanks|thank|hello|dear|good|morning|evening|what|how|when|where|price|prices|quote|quotation|offer|interested|looking|buy|purchase|sign)\b/i',
    ];

    public static function of(WhatsAppConversation $conversation): string
    {
        $country = $conversation->country();

        return $conversation->locale ?? (new Chat($conversation))->user()->locale
            ?? ($country === null || in_array($country, self::ARABIC, true) ? 'ar' : 'en');
    }

    /**
     * Says what $then says in this language. A language that only the bot knows changes the texts alone: the locale of the
     * application is English meanwhile, so links, names of products and what is saved never see it.
     *
     * @param  Closure(): mixed  $then
     */
    public static function speak(string $language, Closure $then): void
    {
        $before = app()->getLocale();
        $instead = app('translator')->getFallback();

        try {
            app()->setLocale(Locales::supports($language) ? $language : 'en');
            app('translator')->setLocale($language);
            app('translator')->setFallback(self::INSTEAD[$language] ?? $instead);
            $then();
        } finally {
            app()->setLocale($before);
            app('translator')->setFallback($instead);
        }
    }

    /** The language of the texts now, also one that only the bot knows. */
    public static function spoken(): string
    {
        return app('translator')->getLocale();
    }

    /** The language of the driver app and of a driver's account: Arabic or English. */
    public static function ofDrivers(): string
    {
        return self::INSTEAD[self::spoken()] ?? app()->getLocale();
    }

    /** Keeps the language of what they have just sent, when it says one. */
    public static function notice(WhatsAppConversation $conversation, Incoming $incoming): void
    {
        $locale = self::chosen($conversation, $incoming) ?? (self::isAnswer($conversation) ? null : self::written($incoming));

        if ($locale !== null && $locale !== $conversation->locale) {
            $conversation->update(['locale' => $locale]);
        }
    }

    /** They asked for a language, with a row of the list or with its name. */
    public static function chosen(WhatsAppConversation $conversation, Incoming $incoming): ?string
    {
        // The name of a company or a person can be any word, and "ไทย" is also a country to deliver to.
        $isText = $incoming->type === 'text' && ! Quote::asksName($conversation) && ! Factory::asksName($conversation) && ! Quote::namesCountry($conversation, $incoming->text);

        foreach (self::ALL as $code => $names) {
            if ($incoming->button === "lang.{$code}" || ($isText && in_array($incoming->plain(), [...array_map(mb_strtolower(...), $names), ...(array) __("bot.words.languages.{$code}", [], 'ar')], true))) {
                return $code;
            }
        }

        return null;
    }

    /** They want to see the list. */
    public static function isAsked(WhatsAppConversation $conversation, Incoming $incoming): bool
    {
        return $incoming->button === 'lang.list'
            || ($incoming->type === 'text' && ! Quote::asksName($conversation) && ! Factory::asksName($conversation) && in_array($incoming->plain(), (array) __('bot.words.languages.list', [], 'ar'), true));
    }

    /** @return list<string> the ten of the list. In Iraq Kurdish stands after Arabic, in place of Thai; its name can be written anywhere. */
    private static function offered(WhatsAppConversation $conversation): array
    {
        return $conversation->country() === 'IQ'
            ? ['en', 'ar', 'ckb', ...array_values(array_diff(array_keys(self::ALL), ['en', 'ar', 'ckb', 'th']))]
            : array_values(array_diff(array_keys(self::ALL), ['ckb']));
    }

    public static function list(WhatsAppConversation $conversation): Reply
    {
        return Reply::text(__('bot.choose_language')."\n\n".__('bot.write_back'))->list(__('bot.buttons.language'),
            collect(self::offered($conversation))->mapWithKeys(fn (string $code): array => ["lang.{$code}" => [self::ALL[$code][0], self::ALL[$code][0] === self::ALL[$code][1] ? '' : self::ALL[$code][1]]])->all());
    }

    /** @return array<string, string> the button that opens the list */
    public static function button(): array
    {
        return ['lang.list' => __('bot.buttons.language')];
    }

    private static function written(Incoming $incoming): ?string
    {
        if ($incoming->type !== 'text') {
            return null;
        }

        // Some keyboards send a letter and its accent apart.
        $text = Normalizer::normalize($incoming->text) ?: $incoming->text;

        return array_find_key(self::SIGNS, fn (string $sign): bool => (bool) preg_match($sign, $text));
    }

    /** What answers a question of ours is a place, a name or a number, often in the other alphabet. */
    private static function isAnswer(WhatsAppConversation $conversation): bool
    {
        return array_intersect_key($conversation->state ?? [], ['fix' => true, 'owner' => true]) !== [] || Quote::isOpen($conversation) || Factory::isOpen($conversation);
    }
}
