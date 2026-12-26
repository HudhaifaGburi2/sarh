<?php

namespace App\Enums;

use App\Models\Site;
use Filament\Support\Contracts\HasLabel;

/** المحور: the direction in which the trucks go. Each has its own security permit (ADR 0030). */
enum Axis: string implements HasLabel
{
    case Basra = 'basra';
    case Jordan = 'jordan';
    case Syria = 'syria';

    public function getLabel(): string
    {
        return $this->label();
    }

    public function label(?string $locale = null): string
    {
        return __("permits.axis.{$this->value}", [], $locale);
    }

    /** What staff chose for the place, or else what its country says: all that leaves by sea goes by Basra. */
    public static function to(Site $destination): self
    {
        return $destination->axis ?? match ($destination->country_iso3) {
            'JOR' => self::Jordan,
            'SYR' => self::Syria,
            default => self::Basra,
        };
    }

    /** @return list<string> where its drivers go, as they would choose it themselves */
    public function countries(): array
    {
        return match ($this) {
            self::Basra => ['IRQ'],
            self::Jordan => ['IRQ', 'JOR'],
            self::Syria => ['IRQ', 'SYR'],
        };
    }
}
