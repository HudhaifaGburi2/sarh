<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/** Photos in a driver's file. The value is also the media collection's name, on the private disk. */
enum DriverDocument: string implements HasLabel
{
    /** استمارة المعلومات on paper: every driver's, read by an AI provider so nobody types it (ADR 0010). */
    case DriverForm = 'driver_form';
    case NationalIdFront = 'national_id_front';
    case NationalIdBack = 'national_id_back';
    case DrivingLicence = 'driving_licence';
    case VehicleRegistration = 'vehicle_registration';
    case Passport = 'passport';
    case TruckInsurance = 'truck_insurance';
    /** تخويل: from the truck's owner, when that is neither the driver nor a partner company. */
    case OwnerPermission = 'owner_permission';

    public function getLabel(): string
    {
        return __("logistics.documents.{$this->value}");
    }

    /** The form holds everything we need. The other papers can be added now, later or never. */
    public function isRequired(): bool
    {
        return $this === self::DriverForm;
    }

    /** Papers whose text is read from the photo. The value is also the paper's name in reader/. */
    public function isRead(): bool
    {
        return in_array($this, [self::DriverForm, self::DrivingLicence], true);
    }
}
