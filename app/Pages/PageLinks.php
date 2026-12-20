<?php

namespace App\Pages;

use Illuminate\Support\Facades\Route;

/** The site pages a block can link to: a choice in the admin, so a link never breaks. */
final class PageLinks
{
    public const ROUTES = ['products.index', 'quote.create', 'about', 'quality', 'logistics', 'markets', 'contact'];

    /** @return array<string, string> route name => label, for the admin */
    public static function options(): array
    {
        return collect(self::ROUTES)->mapWithKeys(fn (string $route): array => [$route => __("pages.links.{$route}")])->all();
    }

    public static function url(mixed $route): ?string
    {
        return is_string($route) && in_array($route, self::ROUTES, true) && Route::has($route) ? route($route) : null;
    }
}
