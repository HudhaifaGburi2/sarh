<?php

namespace App\Models;

use App\Enums\BlockType;
use App\Models\Concerns\ClearsResponseCache;
use App\Pages\BlockData;
use App\Support\Locales;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Arr;

/**
 * One block of a page. data holds its fields; text fields are {"ar": "…", "en": "…"}.
 *
 * @property BlockType $type
 * @property array<string, mixed>|null $data
 * @property bool $is_visible
 * @property int $sort
 */
#[Fillable(['type', 'data', 'is_visible', 'sort'])]
class PageBlock extends Model
{
    use ClearsResponseCache;

    /** @var list<string> */
    protected $touches = ['page'];

    protected function casts(): array
    {
        return [
            'type' => BlockType::class,
            'data' => 'array',
            'is_visible' => 'boolean',
            'sort' => 'integer',
        ];
    }

    /** @return BelongsTo<Page, $this> */
    public function page(): BelongsTo
    {
        return $this->belongsTo(Page::class);
    }

    public function content(): BlockData
    {
        return new BlockData($this->data ?? [], $this->page);
    }

    /** Every text that has Arabic also has $locale (lists are checked item by item). */
    public function isTranslatedInto(string $locale): bool
    {
        if ($locale === Locales::SOURCE) {
            return true;
        }

        $data = $this->data ?? [];

        foreach ($this->type->translatableFields() as $field) {
            $values = str_contains($field, '*') ? (array) data_get($data, $field, []) : [Arr::get($data, $field)];

            foreach ($values as $value) {
                if (is_array($value) && filled($value[Locales::SOURCE] ?? null) && blank($value[$locale] ?? null)) {
                    return false;
                }
            }
        }

        return true;
    }
}
