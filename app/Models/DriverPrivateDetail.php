<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A driver's ID numbers and address, encrypted with APP_KEY. Read by staff with
 * drivers.private only, and each reading is logged; the driver sees the last digits.
 */
#[Fillable(self::FIELDS)]
#[Hidden(['national_id_hash', ...self::FIELDS])]
class DriverPrivateDetail extends Model
{
    /** What the driver app shows by its last signs. */
    public const NUMBERS = ['national_id', 'address', 'residence_card_no', 'licence_no', 'passport_no'];

    /** The other private rows of the paper form (ADR 0010). They never go back to a phone once saved. */
    public const FORM_ROWS = ['neighbourhood', 'national_id_issuer', 'civil_register', 'mother_name', 'wife_name', 'ration_card_no', 'residence_address', 'residence_card_issuer', 'form_phone'];

    /** The card, the account, or who collects the transfer: what PaymentMethod needs. The driver sees the end of a number, and a name in full. */
    public const PAY = 'pay_account';

    public const FIELDS = [...self::NUMBERS, ...self::FORM_ROWS, self::PAY];

    protected $primaryKey = 'driver_id';

    public $incrementing = false;

    protected function casts(): array
    {
        return array_fill_keys(self::FIELDS, 'encrypted');
    }

    protected static function booted(): void
    {
        static::saving(function (self $details): void {
            $details->national_id_hash = filled($details->national_id) ? self::hash($details->national_id) : null;
        });
    }

    public static function hash(string $nationalId): string
    {
        return hash_hmac('sha256', 'national-id:'.$nationalId, (string) config('app.key'));
    }

    /** Already registered, by another driver than this one. */
    public static function isTaken(string $nationalId, ?int $exceptDriverId = null): bool
    {
        return self::query()->where('national_id_hash', self::hash($nationalId))
            ->when($exceptDriverId, fn ($query) => $query->whereKeyNot($exceptDriverId))->exists();
    }

    /** "••••1234", or null when empty. */
    public function masked(string $field): ?string
    {
        $value = (string) $this->getAttribute($field);

        return $value === '' ? null : '••••'.mb_substr($value, -4);
    }

    /** @return BelongsTo<Driver, $this> */
    public function driver(): BelongsTo
    {
        return $this->belongsTo(Driver::class);
    }
}
