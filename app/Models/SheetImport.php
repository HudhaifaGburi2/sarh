<?php

namespace App\Models;

use App\Enums\Source;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * An Excel file a manufacturer filled in, kept as it came, and what became of each row.
 *
 * @property Source $source
 * @property list<array{row: int|string, result: string, number: string|null, tracking: string|null, why: list<string>}> $rows
 */
#[Fillable(['loading_site_id', 'file_name', 'path', 'confirmed', 'needs_review', 'refused', 'unchanged', 'rows', 'source', 'created_by'])]
class SheetImport extends Model
{
    public const DISK = 'local';

    protected $attributes = ['rows' => '[]'];

    protected function casts(): array
    {
        return ['source' => Source::class, 'rows' => 'array'];
    }

    /** @return BelongsTo<Site, $this> */
    public function loadingSite(): BelongsTo
    {
        return $this->belongsTo(Site::class, 'loading_site_id')->withTrashed();
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
