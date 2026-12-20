<?php

namespace App\Models\Concerns;

use App\Support\CatalogueMenu;

/** Clears the cached navigation catalogue when a category or grade changes. */
trait FlushesCatalogueMenu
{
    public static function bootFlushesCatalogueMenu(): void
    {
        static::saved(fn () => CatalogueMenu::flush());
        static::deleted(fn () => CatalogueMenu::flush());
        // Both catalogue models soft-delete, so they can also come back.
        static::restored(fn () => CatalogueMenu::flush());
    }
}
