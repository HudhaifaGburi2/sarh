<?php

namespace App\Models\Contracts;

/** A record that can say which locales have every required text (see HasTranslationStatus). */
interface ReportsTranslationStatus
{
    /** @return array<string, bool> locale => complete */
    public function translationStatus(): array;
}
