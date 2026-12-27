<?php

namespace App\Pages;

use App\Models\Media;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Support\Locales;
use App\Support\LocalizedText;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * Catalogue data for the home blocks: one showcase panel per published category, with three
 * facts read from its grades (specifications over adjectives), and the featured grades.
 */
final class Showcase
{
    /**
     * @return list<array{category: ProductCategory, name: LocalizedText, tagline: LocalizedText, image: Media|null, facts: list<array{label: string, value: string}>}>
     */
    public static function panels(?string $locale = null): array
    {
        $locale ??= app()->getLocale();

        return ProductCategory::query()->published()->ordered()
            ->with(['media', 'products' => fn ($query) => $query->published()->ordered()->with('media')])
            ->get()
            ->filter(fn (ProductCategory $category): bool => $category->products->isNotEmpty())
            ->map(function (ProductCategory $category) use ($locale): array {
                $grades = $category->products;
                $hero = $category->getFirstMedia('hero');
                $image = $hero instanceof Media ? $hero : $grades->map(fn (Product $grade): ?Media => $grade->cardImage())->filter()->first();

                $standards = $grades->flatMap(fn (Product $grade): array => $grade->setRelation('category', $category)->standards())
                    ->flatMap(fn (string $standard): array => array_map('trim', explode('/', $standard)))->filter()->unique()->take(4)->values()->all();
                $ports = $grades->flatMap(fn (Product $grade): array => (array) ($grade->getTranslation('loading_ports', $locale, false) ?: $grade->getTranslation('loading_ports', Locales::SOURCE, false)))
                    ->map(fn (mixed $port): string => trim((string) $port))->filter()->unique()->take(3)->values()->all();

                $facts = [['label' => __('pages.showcase.grades'), 'value' => trans_choice('pages.showcase.grade_count', $grades->count(), ['count' => $grades->count()])]];
                if ($standards !== []) {
                    $facts[] = ['label' => __('pages.showcase.standards'), 'value' => implode(', ', str_replace(' ', "\u{00A0}", $standards))];
                }
                if ($ports !== []) {
                    $facts[] = ['label' => __('pages.showcase.ports'), 'value' => implode(Locales::listSeparator($locale), $ports)];
                }

                return [
                    'category' => $category,
                    'name' => $category->localized('name', $locale),
                    'tagline' => $category->localized('tagline', $locale),
                    'image' => $image instanceof Media ? $image : null,
                    'facts' => $facts,
                ];
            })
            ->values()->all();
    }

    /**
     * Grades marked featured in the admin; while none are, the first published grades.
     *
     * @return Collection<int, Product>
     */
    public static function featuredGrades(int $limit = 10): Collection
    {
        $query = fn (): Builder => Product::query()->published()->forCards()->ordered();

        $featured = $query()->where('is_featured', true)->limit($limit)->get();

        return $featured->isNotEmpty() ? $featured : $query()->limit($limit)->get();
    }
}
