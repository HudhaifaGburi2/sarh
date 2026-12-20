<?php

namespace App\Models\Concerns;

use App\Support\Locales;

/**
 * Translation completeness per locale, for the admin's "AR ✓ EN ✗" indicator.
 * A locale is complete when every attribute in requiredTranslations() has text.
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
}
