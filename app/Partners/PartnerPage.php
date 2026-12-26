<?php

namespace App\Partners;

use App\Enums\OrganizationType;

/** A page of a company's account. What a company is decides which it has; the first one opens first. */
enum PartnerPage: string
{
    case Orders = 'orders';
    case Requests = 'requests';
    case Loads = 'loads';
    case Trips = 'trips';
    case Drivers = 'drivers';
    case Groups = 'groups';
    case Permits = 'permits';
    case Trucks = 'trucks';
    case Certificates = 'certificates';
    case Clearances = 'clearances';

    /** @return list<self> */
    public static function of(OrganizationType $type): array
    {
        return match ($type) {
            OrganizationType::Merchant => [self::Orders, self::Requests],
            OrganizationType::Carrier => [self::Loads, self::Trips, self::Drivers],
            OrganizationType::Manufacturer => [self::Groups, self::Permits, self::Trucks, self::Certificates],
            OrganizationType::Broker => [self::Clearances],
        };
    }

    /** The Livewire component, App\Livewire\Account. */
    public function component(): string
    {
        return "account.{$this->value}";
    }

    public function label(): string
    {
        return __("partners.pages.{$this->value}");
    }

    public function icon(): string
    {
        return match ($this) {
            self::Orders => 'package',
            self::Requests, self::Certificates, self::Permits => 'file-text',
            self::Loads => 'route',
            self::Trips => 'banknote',
            self::Drivers, self::Groups => 'user',
            self::Trucks => 'truck',
            self::Clearances => 'file-text',
        };
    }
}
