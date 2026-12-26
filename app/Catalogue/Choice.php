<?php

namespace App\Catalogue;

use App\Models\Product;
use App\Support\LocalizedText;
use Illuminate\Support\Str;

/**
 * One thing a client can choose on a product's card, such as a grade's name in their market or a form of sulfur
 * (ADR 0025). It is what they ask for, never a promise. Staff write the choices in the admin.
 */
final readonly class Choice
{
    /** @param Product|null $product the grade whose page has the specs of this choice */
    public function __construct(public string $key, public LocalizedText $name, public ?string $note = null, public ?Product $product = null) {}

    /** @param array<string, mixed> $row as the admin saves it */
    public static function fromRow(array $row, ?Product $product, string $locale): self
    {
        $arabic = trim((string) ($row['name_ar'] ?? ''));
        $english = trim((string) ($row['name_en'] ?? ''));
        $text = $locale === 'en' && $english !== '' ? new LocalizedText($english, 'en') : new LocalizedText($arabic, 'ar', $locale !== 'ar');

        return new self(self::key($english ?: $arabic), $text, trim((string) ($row['note'] ?? '')) ?: null, $product);
    }

    public static function ofGrade(Product $product, string $locale): self
    {
        $name = filled($product->grade_code) ? new LocalizedText((string) $product->grade_code, $locale) : $product->localized('name', $locale);

        return new self('g'.$product->id, $name, $product->standard, $product);
    }

    /** "60/70" → "60-70", "VG 30" → "vg-30": what the link carries. */
    private static function key(string $name): string
    {
        return Str::slug(str_replace('/', ' ', $name)) ?: substr(sha1($name), 0, 8);
    }
}
