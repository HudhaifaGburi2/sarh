<?php

namespace App\Models;

use App\Support\Phone;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One driver in a برقية, with their form as it was sent: the driver may have no account with us, or change it later.
 *
 * @property array<string, string> $details the rows of DriverSheet::FORM
 */
#[Fillable(['full_name', 'plate', 'details', 'refused_at', 'problem'])]
#[Hidden(['details'])]
class PermitName extends Model
{
    protected static function booted(): void
    {
        static::saving(function (PermitName $name): void {
            $id = $name->details['national_id'] ?? '';
            $name->national_id_hash = $id === '' ? null : DriverPrivateDetail::hash($id);
        });
    }

    protected function casts(): array
    {
        return ['details' => 'encrypted:array', 'refused_at' => 'datetime'];
    }

    /** @return BelongsTo<PermitList, $this> */
    public function list(): BelongsTo
    {
        return $this->belongsTo(PermitList::class, 'permit_list_id');
    }

    /** @return list<string> of DriverSheet::FORM: what the factory or we cannot do without, and is missing or wrong */
    public function gaps(): array
    {
        $its = $this->details;

        return array_keys(array_filter([
            'national_id' => ! preg_match('/^(\d{12}|[A-Z0-9]{5,20})$/', $its['national_id'] ?? ''),
            'plate_number' => ($its['plate_number'] ?? '') === '',
            'phone' => Phone::e164($its['phone'] ?? null) === null,
        ]));
    }
}
