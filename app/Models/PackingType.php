<?php

namespace App\Models;

use App\Models\Concerns\HasTranslationStatus;
use App\Models\Concerns\LogsChanges;
use App\Models\Contracts\ReportsTranslationStatus;
use Database\Factories\PackingTypeFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Spatie\Translatable\HasTranslations;

/** A way a grade can be packed and shipped, such as drums of 180 kg. icon is a sprite name. */
#[Fillable(['key', 'name', 'description', 'icon', 'sort'])]
class PackingType extends Model implements ReportsTranslationStatus
{
    /** @use HasFactory<PackingTypeFactory> */
    use HasFactory, HasTranslations, HasTranslationStatus, LogsChanges;

    /** @var list<string> */
    public array $translatable = ['name', 'description'];

    protected function casts(): array
    {
        return ['sort' => 'integer'];
    }

    public function requiredTranslations(): array
    {
        return ['name'];
    }

    /** @param  Builder<self>  $query */
    public function scopeOrdered(Builder $query): void
    {
        $query->orderBy('sort')->orderBy('id');
    }
}
