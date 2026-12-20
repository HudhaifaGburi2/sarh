<?php

namespace App\Models;

use App\Models\Concerns\ClearsResponseCache;
use App\Models\Concerns\HasTranslationStatus;
use App\Models\Concerns\LogsChanges;
use App\Models\Contracts\ReportsTranslationStatus;
use Database\Factories\MarketFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Spatie\Translatable\HasTranslations;

/**
 * A country we sell to, for the markets map. country_iso3 is ISO 3166-1 alpha-3
 * (Saudi Arabia is SAU, never KSA). notes are internal.
 */
#[Fillable(['country_iso3', 'name', 'is_active', 'notes', 'latitude', 'longitude', 'sort'])]
class Market extends Model implements ReportsTranslationStatus
{
    /** @use HasFactory<MarketFactory> */
    use ClearsResponseCache, HasFactory, HasTranslations, HasTranslationStatus, LogsChanges;

    /** @var list<string> */
    public array $translatable = ['name'];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'latitude' => 'float',
            'longitude' => 'float',
            'sort' => 'integer',
        ];
    }

    public function requiredTranslations(): array
    {
        return ['name'];
    }

    /** @param  Builder<self>  $query */
    public function scopeActive(Builder $query): void
    {
        $query->where('is_active', true);
    }

    /** @param  Builder<self>  $query */
    public function scopeOrdered(Builder $query): void
    {
        $query->orderBy('sort')->orderBy('id');
    }
}
