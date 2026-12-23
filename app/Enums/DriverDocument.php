<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/** Photos in a driver's file. The value is also the media collection's name, on the private disk. */
enum DriverDocument: string implements HasLabel
{
    case NationalIdFront = 'national_id_front';
    case NationalIdBack = 'national_id_back';
    case DrivingLicence = 'driving_licence';
    case VehicleRegistration = 'vehicle_registration';
    case Passport = 'passport';

    public function getLabel(): string
    {
        return __("logistics.documents.{$this->value}");
    }

    /** A passport is needed for trips abroad only; the reviewer sees when it is missing. */
    public function isRequired(): bool
    {
        return $this !== self::Passport;
    }
}
