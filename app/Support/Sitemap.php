<?php

namespace App\Support;

use App\Models\Page;
use App\Models\Product;
use App\Models\ProductCategory;
use Illuminate\Support\Carbon;

/**
 * What search engines may index: the published pages, the catalogue, its categories and
 * grades. Each entry has its address per language; a grade not yet translated into
 * English has only its Arabic address, as its English page is marked noindex.
 */
final class Sitemap
{
    /** @return list<array{urls: array<string, string>, lastmod: Carbon|null}> */
    public static function entries(): array
    {
        $locales = Locales::codes();
        $everywhere = fn (callable $url): array => collect($locales)->mapWithKeys(fn (string $locale): array => [$locale => $url($locale)])->all();

        // The products page is in the catalogue below: it is there without its texts too.
        $pages = Page::query()->published()->where('slug', '!=', 'products')->orderBy('sort')->orderBy('id')->get()
            ->map(fn (Page $page): array => ['urls' => $everywhere($page->publicUrl(...)), 'lastmod' => $page->updated_at]);

        $categories = ProductCategory::query()->published()->orderBy('sort')->orderBy('id')->get();
        $grades = Product::query()->published()->with('category')->ordered()->get();

        $catalogue = [[
            'urls' => $everywhere(fn (string $locale): string => url("{$locale}/products")),
            'lastmod' => collect([$categories->max('updated_at'), $grades->max('updated_at')])->filter()->max(),
        ]];

        $categoryEntries = $categories->map(fn (ProductCategory $category): array => [
            'urls' => $everywhere($category->publicUrl(...)),
            'lastmod' => $category->updated_at,
        ]);

        $gradeEntries = $grades->map(fn (Product $grade): array => [
            'urls' => collect($locales)
                ->filter(fn (string $locale): bool => $locale === Locales::SOURCE || $grade->isTranslatedInto($locale))
                ->mapWithKeys(fn (string $locale): array => [$locale => $grade->publicUrl($locale)])
                ->all(),
            'lastmod' => $grade->updated_at,
        ]);

        return [...$pages->all(), ...$catalogue, ...$categoryEntries->all(), ...$gradeEntries->all()];
    }
}
