<?php

namespace App\Models;

use App\Certificates\CertificateFacts;
use App\Enums\CertificateBasis;
use App\Enums\CertificateProblem;
use App\Enums\CertificateStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Casts\AsEnumCollection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * البوجر: the manufacturer's word that the truck is loaded, with its number, weight and seals
 * (ADR 0013). Changed only by the actions in App\Certificates.
 *
 * @property CertificateBasis $basis
 * @property CertificateStatus $status
 * @property Collection<int, CertificateProblem> $problems
 * @property list<string> $seals
 * @property array<string, string>|null $raw
 * @property Carbon|null $issued_on
 * @property Carbon|null $left_at
 * @property Carbon|null $confirmed_at
 */
#[Fillable([
    'shipment_id', 'issuer', 'certificate_no', 'issued_on', 'driver_name', 'plate', 'product', 'consignee', 'volume_l', 'net_kg',
    'seals', 'left_at', 'raw', 'basis', 'status', 'problems', 'void_reason', 'sheet_import_id', 'created_by', 'confirmed_by', 'confirmed_at',
])]
class LoadingCertificate extends Model
{
    protected $attributes = ['status' => 'needs_review', 'seals' => '[]', 'problems' => '[]'];

    protected function casts(): array
    {
        return [
            'basis' => CertificateBasis::class,
            'status' => CertificateStatus::class,
            'problems' => AsEnumCollection::of(CertificateProblem::class),
            'issued_on' => 'date',
            'volume_l' => 'integer',
            'net_kg' => 'integer',
            'seals' => 'array',
            'left_at' => 'datetime',
            'raw' => 'array',
            'confirmed_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Shipment, $this> */
    public function shipment(): BelongsTo
    {
        return $this->belongsTo(Shipment::class);
    }

    /** @return HasMany<CertificateSeal, $this> */
    public function sealRows(): HasMany
    {
        return $this->hasMany(CertificateSeal::class);
    }

    /** @return BelongsTo<SheetImport, $this> */
    public function sheet(): BelongsTo
    {
        return $this->belongsTo(SheetImport::class, 'sheet_import_id');
    }

    /** @return BelongsTo<User, $this> */
    public function confirmer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'confirmed_by');
    }

    public function isConfirmed(): bool
    {
        return $this->status === CertificateStatus::Confirmed;
    }

    public function isBlocked(): bool
    {
        return $this->problems->contains(fn (CertificateProblem $problem): bool => $problem->isBlocking());
    }

    public function facts(): CertificateFacts
    {
        return new CertificateFacts(
            number: $this->certificate_no, issuedOn: $this->issued_on?->toDateString(), driverName: $this->driver_name, plate: $this->plate,
            product: $this->product, consignee: $this->consignee, volumeL: $this->volume_l, netKg: $this->net_kg,
            seals: $this->seals, leftAt: $this->left_at?->toImmutable(), raw: $this->raw,
        );
    }
}
