<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/** A paper in a truck's customs file. Some we already have from the trip and from the driver; the others are uploaded. */
enum CustomsPaperKind: string implements HasLabel
{
    // Uploaded, for one truck or for all trucks of an order
    case Invoice = 'invoice';
    case PackingList = 'packing_list';
    case Origin = 'origin';
    case ExportPermit = 'export_permit';
    case Quality = 'quality';
    case Contract = 'contract';
    case Waybill = 'waybill';
    case Authorisation = 'authorisation';
    // From the trip and the driver's file
    case Certificate = 'certificate';
    case Passport = 'passport';
    case DrivingLicence = 'driving_licence';
    case VehicleRegistration = 'vehicle_registration';
    case TruckInsurance = 'truck_insurance';
    case NationalId = 'national_id';
    // What came of it
    case Declaration = 'declaration';
    case Other = 'other';

    public function getLabel(): string
    {
        return $this->label();
    }

    public function label(?string $locale = null): string
    {
        return __("customs.paper.{$this->value}", [], $locale);
    }

    /** @return list<self> that a file can be asked to have */
    public static function askable(): array
    {
        return array_filter(self::cases(), fn (self $kind): bool => ! in_array($kind, [self::Declaration, self::Other], true));
    }

    /** @return list<self> given to us as a file for customs */
    public static function uploaded(): array
    {
        return array_values(array_filter(self::cases(), fn (self $kind): bool => ! $kind->isDrivers() && $kind !== self::Certificate));
    }

    /** One of the driver's own papers: private, and shown to the broker only while the file is open. */
    public function isDrivers(): bool
    {
        return $this->driverDocuments() !== [];
    }

    /** @return list<DriverDocument> its photos in the driver's file */
    public function driverDocuments(): array
    {
        return match ($this) {
            self::Passport => [DriverDocument::Passport],
            self::DrivingLicence => [DriverDocument::DrivingLicence],
            self::VehicleRegistration => [DriverDocument::VehicleRegistration],
            self::TruckInsurance => [DriverDocument::TruckInsurance],
            self::NationalId => [DriverDocument::NationalIdFront, DriverDocument::NationalIdBack],
            default => [],
        };
    }
}
