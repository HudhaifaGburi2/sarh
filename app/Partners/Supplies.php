<?php

namespace App\Partners;

use App\Enums\ProductFamily;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\Site;
use Illuminate\Support\Collection;

/**
 * The products a factory chooses from: the categories of the catalogue, so a product that staff add is offered here by
 * itself (ADR 0031). A category stands for its published grades; staff can narrow them on the site's page.
 */
final class Supplies
{
    /** @return Collection<int, string> category id => name */
    public static function options(?string $locale = null): Collection
    {
        return ProductCategory::query()->published()->whereHas('products', fn ($grades) => $grades->where('is_published', true))->ordered()->get()
            ->mapWithKeys(fn (ProductCategory $category): array => [$category->id => $category->localized('name', $locale)->text]);
    }

    /**
     * @param  array<array-key, mixed>  $categories
     * @return list<int> their published grades
     */
    public static function products(array $categories): array
    {
        return array_values(Product::query()->published()->whereIn('category_id', array_map(intval(...), $categories))->pluck('id')->all());
    }

    /** @return list<int> the categories a site has a grade of */
    public static function of(Site $site): array
    {
        return array_values($site->products()->pluck('category_id')->unique()->map(fn (mixed $id): int => (int) $id)->all());
    }

    /** @return list<int> the categories that a text names, in Arabic, English or the bot's own words */
    public static function named(string $text): array
    {
        $names = [self::options('ar'), self::options('en')];
        $text = mb_strtolower($text);
        $family = ProductFamily::named($text);

        return ProductCategory::query()->whereKey($names[0]->keys())->get()
            ->filter(fn (ProductCategory $category): bool => ($family !== null && $category->family === $family)
                || array_any($names, fn (Collection $of): bool => str_contains($text, mb_strtolower((string) $of[$category->id]))))
            ->map(fn (ProductCategory $category): int => $category->id)->values()->all();
    }
}
