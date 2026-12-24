<?php

namespace App\Models;

use App\Enums\TruckBody;
use App\Enums\TruckOwnership;
use Database\Factories\VehicleFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * A truck, with its tank or its flatbed.
 *
 * @property TruckOwnership $ownership
 * @property TruckBody $body
 * @property Carbon|null $registration_expires_on
 * @property Carbon|null $insurance_expires_on
 * @property bool|null $is_heated
 */
#[Fillable([
    'organization_id', 'ownership', 'body', 'owner_name', 'plate_country_iso3', 'plate_number', 'plate_letter', 'plate_region_code',
    'trailer_plate', 'make', 'colour', 'model_year', 'chassis_no', 'registration_no', 'registration_expires_on', 'insurance_expires_on',
    'tank_capacity_l', 'is_heated',
])]
class Vehicle extends Model
{
    /** @use HasFactory<VehicleFactory> */
    use HasFactory;

    protected $attributes = ['ownership' => 'driver', 'body' => 'tank', 'plate_country_iso3' => 'IRQ', 'plate_letter' => '', 'plate_region_code' => ''];

    protected function casts(): array
    {
        return [
            'ownership' => TruckOwnership::class,
            'body' => TruckBody::class,
            'registration_expires_on' => 'date',
            'insurance_expires_on' => 'date',
            'is_heated' => 'boolean',
            'model_year' => 'integer',
            'tank_capacity_l' => 'integer',
        ];
    }

    /** @return BelongsTo<Organization, $this> */
    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    /** @return HasMany<Driver, $this> */
    public function drivers(): HasMany
    {
        return $this->hasMany(Driver::class);
    }

    /** "12345 · 22J": the number, then العائدية (governorate code and letter). */
    public function plate(): string
    {
        return trim($this->plate_number.' · '.$this->plate_region_code.$this->plate_letter, ' ·');
    }
}
