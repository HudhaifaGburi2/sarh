<?php

namespace App\Models;

use App\Models\Concerns\ClearsResponseCache;
use App\Models\Concerns\HasTranslationStatus;
use App\Models\Concerns\LogsChanges;
use Database\Factories\ProductSpecFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\Translatable\HasTranslations;

/**
 * One spec value for a grade: a range (50–70), a minimum (≥ 100), a maximum (≤ 0.5)
 * or text. is_typical marks values that are typical rather than guaranteed.
 */
#[Fillable(['product_id', 'spec_definition_id', 'value_min', 'value_max', 'value_text', 'is_typical', 'sort'])]
class ProductSpec extends Model
{
    /** @use HasFactory<ProductSpecFactory> */
    use ClearsResponseCache, HasFactory, HasTranslations, HasTranslationStatus, LogsChanges;

    /** @var list<string> */
    public array $translatable = ['value_text'];

    protected function casts(): array
    {
        return [
            'value_min' => 'float',
            'value_max' => 'float',
            'is_typical' => 'boolean',
            'sort' => 'integer',
        ];
    }

    public function requiredTranslations(): array
    {
        return [];
    }

    /** A text value ("Positive") instead of numbers, in any language. */
    public function hasText(): bool
    {
        return array_filter($this->getTranslations('value_text'), 'filled') !== [];
    }

    /** @return BelongsTo<Product, $this> */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /** @return BelongsTo<SpecDefinition, $this> */
    public function definition(): BelongsTo
    {
        return $this->belongsTo(SpecDefinition::class, 'spec_definition_id');
    }

    /**
     * The value as shown in the spec table, without the unit: "50–70", "≥ 100",
     * "≤ 0.5", "1.01" or the text. Numbers use Latin digits and stay left to right.
     */
    public function displayValue(?string $locale = null): string
    {
        $locale ??= app()->getLocale();
        $text = $this->getTranslation('value_text', $locale);

        return match (true) {
            filled($text) => (string) $text,
            $this->value_min !== null && $this->value_max !== null && $this->value_min === $this->value_max => self::number($this->value_min),
            $this->value_min !== null && $this->value_max !== null => self::number($this->value_min).'–'.self::number($this->value_max),
            $this->value_min !== null => __('catalogue.spec.min', ['value' => self::number($this->value_min)], $locale),
            $this->value_max !== null => __('catalogue.spec.max', ['value' => self::number($this->value_max)], $locale),
            default => '—',
        };
    }

    /** "50–70 0.1 mm": the value with the unit from the definition. Text values have no unit. */
    public function displayWithUnit(?string $locale = null): string
    {
        $locale ??= app()->getLocale();
        $value = $this->displayValue($locale);
        $unit = $this->definition?->unit;

        if (! $unit || $value === '—' || filled($this->getTranslation('value_text', $locale))) {
            return $value;
        }

        return "{$value} {$unit}";
    }

    private static function number(float $value): string
    {
        return rtrim(rtrim(number_format($value, 4, '.', ','), '0'), '.');
    }
}
