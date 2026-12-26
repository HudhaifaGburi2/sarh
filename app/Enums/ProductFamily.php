<?php

namespace App\Enums;

use App\Models\Product;
use App\WhatsApp\Bot\Language;
use Filament\Support\Contracts\HasLabel;
use Illuminate\Database\Eloquent\Builder;

/**
 * The three products of the company, as the WhatsApp bot offers them (ADR 0024). They are always there; the
 * catalogue adds grades to one when a category of the website says that it holds it.
 */
enum ProductFamily: string implements HasLabel
{
    case Bitumen = 'bitumen';
    case Sulfur = 'sulfur';
    case CrudeOil = 'crude_oil';

    /** Other words people write for them. */
    private const WORDS = [
        'bitumen' => ['بتومين', 'بيتومن', 'البتومين', 'قير', 'اسفلت', 'أسفلت', 'إسفلت', 'asphalt', 'bitumin'],
        'sulfur' => ['sulphur', 'गंधक', 'सल्फर', 'গন্ধক', '硫黄'],
        'crude_oil' => ['النفط الخام', 'crude', 'petrole brut'],
    ];

    /** In the language of the reader, also one that only the bot knows. */
    public function getLabel(): string
    {
        return $this->label();
    }

    public function label(?string $locale = null): string
    {
        return __("bot.families.{$this->value}", [], $locale);
    }

    /** The one that a text names, in any language of the bot. Null when it names none, or more than one. */
    public static function named(string $text): ?self
    {
        $text = mb_strtolower($text);
        $named = array_filter(self::cases(), fn (self $family): bool => array_any(
            [...self::WORDS[$family->value], ...array_map($family->label(...), array_keys(Language::ALL))],
            // Whole words only where words have spaces; an Arabic one may begin with "ال".
            fn (string $name): bool => preg_match('/\p{Han}|\p{Thai}/u', $name)
                ? str_contains($text, $name)
                : preg_match('/(?<![\p{L}\p{M}])(?:ال)?'.preg_quote(mb_strtolower($name), '/').'(?![\p{L}\p{M}])/u', $text) === 1,
        ));

        return count($named) === 1 ? reset($named) : null;
    }

    /** @return Builder<Product> its published grades */
    public function products(): Builder
    {
        return Product::query()->published()->whereHas('category', fn (Builder $category) => $category->where('family', $this));
    }

    /** Sulfur is solid and crude oil is only sent in bulk. A packing that staff add later is offered for all. */
    public function comesIn(string $packing): bool
    {
        return ! in_array($packing, match ($this) {
            self::Bitumen => [],
            // Lumps and powder: not for a heated tanker.
            self::Sulfur => ['drums_180kg', 'bitubag', 'flexitank', 'bulk_truck'],
            self::CrudeOil => ['drums_180kg', 'bitubag', 'jumbo_bag_1mt', 'flexitank'],
        }, true);
    }
}
