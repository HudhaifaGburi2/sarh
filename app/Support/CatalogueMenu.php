<?php

namespace App\Support;

use App\Models\Product;
use App\Models\ProductCategory;
use Illuminate\Support\Facades\Cache;

/**
 * Published categories with their first grades, for the header mega-menu, the footer
 * and the home page. Cached for every request and locale (the names keep all their
 * translations); saving a category or grade clears it (FlushesCatalogueMenu).
 *
 * @phpstan-type MenuCategory array{slug: string, color: string, name: array<string, string>, tagline: array<string, string>, grades: list<string>}
 */
final class CatalogueMenu
{
    public const CACHE_KEY = 'catalogue.menu';

    /** @return array<int, MenuCategory> */
    public static function categories(): array
    {
        return Cache::rememberForever(self::CACHE_KEY, self::build(...));
    }

    /** @return array<int, MenuCategory> */
    private static function build(): array
    {
        return ProductCategory::query()
            ->published()
            ->ordered()
            ->with(['products' => fn ($query) => $query->where('is_published', true)->ordered()])
            ->get()
            ->map(self::entry(...))
            ->values()
            ->all();
    }

    /** @return MenuCategory */
    private static function entry(ProductCategory $category): array
    {
        return [
            'slug' => $category->slug,
            'color' => $category->product_color->value,
            'name' => $category->getTranslations('name'),
            'tagline' => $category->getTranslations('tagline'),
            'grades' => $category->products
                ->map(fn (Product $product): string => (string) ($product->grade_code ?: $product->getTranslation('name', Locales::SOURCE)))
                ->take(4)->values()->all(),
        ];
    }

    /** @param array<string, string> $translations */
    public static function text(array $translations, ?string $locale = null): string
    {
        $locale ??= app()->getLocale();

        return $translations[$locale] ?? $translations[Locales::SOURCE] ?? '';
    }

    public static function flush(): void
    {
        Cache::forget(self::CACHE_KEY);
    }
}
