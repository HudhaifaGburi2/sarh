<?php

namespace App\Models\Concerns;

use App\Support\Locales;
use App\Support\LocalizedText;

/**
 * Translation completeness per locale, for the admin's "AR ✓ EN ✗" indicator.
 * A locale is complete when every attribute in requiredTranslations() has text.
 * localized() gives the public pages a field's text, falling back to the Arabic source.
 */
trait HasTranslationStatus
{
    /** @return list<string> */
    abstract public function requiredTranslations(): array;

    /** @return array<string, bool> locale => complete */
    public function translationStatus(): array
    {
        $status = [];

        foreach (Locales::codes() as $locale) {
            $status[$locale] = collect($this->requiredTranslations())
                ->every(fn (string $attribute): bool => filled($this->getTranslation($attribute, $locale, false)));
        }

        return $status;
    }

    public function isFullyTranslated(): bool
    {
        return ! in_array(false, $this->translationStatus(), true);
    }

    public function isTranslatedInto(string $locale): bool
    {
        return $this->translationStatus()[$locale] ?? false;
    }

    /**
     * The attribute's text in $locale (the page's locale by default), or the Arabic source
     * text, marked as a fallback, when there is none. A list attribute is joined.
     */
    public function localized(string $attribute, ?string $locale = null): LocalizedText
    {
        $locale ??= app()->getLocale();

        foreach (array_unique([$locale, Locales::SOURCE]) as $candidate) {
            $value = $this->getTranslation($attribute, $candidate, false);
            $text = is_array($value)
                ? implode(Locales::listSeparator($candidate), array_filter(array_map('strval', $value)))
                : (string) $value;

            if (trim($text) !== '') {
                return new LocalizedText($text, $candidate, $candidate !== $locale);
            }
        }

        return new LocalizedText('', $locale);
    }
}
