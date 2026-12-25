<?php

namespace App\WhatsApp\Bot;

use App\Models\WhatsAppConversation;
use App\WhatsApp\Incoming;

/**
 * Arabic or English in the chat (ADR 0022). WhatsApp does not tell us the language of the phone, so it is, in this
 * order: what they chose or wrote in here, the language of their account, and the country of their number.
 */
final class Language
{
    /** Countries where the first message is in Arabic. Everyone else is greeted in English. */
    private const ARABIC = ['IQ', 'SY', 'JO', 'LB', 'PS', 'KW', 'SA', 'AE', 'QA', 'BH', 'OM', 'YE', 'EG', 'SD', 'LY', 'TN', 'DZ', 'MA', 'MR', 'SO', 'DJ', 'KM'];

    /** Only people who write English use these. "hi", "ok" and names of products say nothing: people who write Arabic type them too. */
    private const ENGLISH = '/\b(the|i|we|you|your|is|are|am|do|does|can|could|need|want|would|like|please|thanks|thank|hello|dear|good|morning|evening|what|how|when|where|price|prices|quote|quotation|offer|interested|looking|buy|purchase|sign)\b/i';

    public static function of(WhatsAppConversation $conversation): string
    {
        $country = $conversation->country();

        return $conversation->locale ?? (new Chat($conversation))->user()->locale
            ?? ($country === null || in_array($country, self::ARABIC, true) ? 'ar' : 'en');
    }

    /** Keeps the language of what they have just sent, when it says one. */
    public static function notice(WhatsAppConversation $conversation, Incoming $incoming): void
    {
        $locale = self::chosen($conversation, $incoming) ?? (self::isAnswer($conversation) ? null : self::written($incoming));

        if ($locale !== null && $locale !== $conversation->locale) {
            $conversation->update(['locale' => $locale]);
        }
    }

    /** They asked for a language, with the button or with its name. */
    public static function chosen(WhatsAppConversation $conversation, Incoming $incoming): ?string
    {
        return match (true) {
            in_array($incoming->button, ['lang.ar', 'lang.en'], true) => substr((string) $incoming->button, 5),
            // The name of a company or a person can be any word.
            $incoming->type !== 'text' || Quote::asksName($conversation) => null,
            in_array($incoming->plain(), (array) __('bot.words.arabic', [], 'ar'), true) => 'ar',
            in_array($incoming->plain(), (array) __('bot.words.english', [], 'ar'), true) => 'en',
            default => null,
        };
    }

    /** @return array<string, string> the button that changes to the other language, with its own name on it */
    public static function button(): array
    {
        return ['lang.'.(app()->getLocale() === 'ar' ? 'en' : 'ar') => __('bot.buttons.language')];
    }

    private static function written(Incoming $incoming): ?string
    {
        return match (true) {
            $incoming->type !== 'text' => null,
            (bool) preg_match('/(?:(?=\p{L})\p{Arabic}){2}/u', $incoming->text) => 'ar',
            (bool) preg_match(self::ENGLISH, $incoming->text) => 'en',
            default => null,
        };
    }

    /** What answers a question of ours is a place, a name or a number, often in the other alphabet. */
    private static function isAnswer(WhatsAppConversation $conversation): bool
    {
        return array_intersect_key($conversation->state ?? [], ['fix' => true, 'owner' => true]) !== [] || Quote::isOpen($conversation);
    }
}
