<?php

namespace App\WeighSlips;

use App\Certificates\CertificateFacts;
use App\Certificates\Quantity;
use App\Models\ShipmentPaper;
use App\Support\TypedDate;

/** What a slip of the factory's scale says, typed by our staff or read from a photo. Weights in kilograms. */
final readonly class SlipFacts
{
    public function __construct(
        public ?string $number = null,
        /** Y-m-d */
        public ?string $weighedOn = null,
        public ?int $emptyKg = null,
        public ?int $totalKg = null,
        public ?int $netKg = null,
        public ?string $driverName = null,
        public ?string $plate = null,
    ) {}

    public static function fromPhoto(ShipmentPaper $paper): self
    {
        $value = $paper->values ?? [];
        $text = fn (string $key, int $length): ?string => mb_substr(trim($value[$key] ?? ''), 0, $length) ?: null;

        return new self(
            number: CertificateFacts::code($value['slip_no'] ?? ''), weighedOn: TypedDate::parse($value['weighed_on'] ?? ''),
            emptyKg: Quantity::kg($value['empty'] ?? null), totalKg: Quantity::kg($value['total'] ?? null), netKg: Quantity::kg($value['net'] ?? null),
            driverName: $text('driver_name', 160), plate: $text('plate', 60),
        );
    }

    public function sumIsWrong(): bool
    {
        return $this->emptyKg !== null && $this->totalKg !== null && $this->netKg !== null && $this->totalKg - $this->emptyKg !== $this->netKg;
    }
}
