<?php

namespace App\Partners;

use App\Enums\OrganizationType;

/** Who somebody says they are on the registration page (ADR 0031). It chooses the form, and gives no access. */
enum AccountKind: string
{
    case Merchant = 'merchant';
    case Factory = 'factory';
    case Carrier = 'carrier';
    case Broker = 'broker';
    case Driver = 'driver';

    /** What is registered here: a driver does that in the driver app. */
    public function company(): ?OrganizationType
    {
        return match ($this) {
            self::Merchant => OrganizationType::Merchant,
            self::Factory => OrganizationType::Manufacturer,
            self::Carrier => OrganizationType::Carrier,
            self::Broker => OrganizationType::Broker,
            self::Driver => null,
        };
    }

    public static function of(OrganizationType $type): self
    {
        return match ($type) {
            OrganizationType::Merchant => self::Merchant,
            OrganizationType::Manufacturer => self::Factory,
            OrganizationType::Carrier => self::Carrier,
            OrganizationType::Broker => self::Broker,
        };
    }

    public function label(): string
    {
        return __("register.kinds.{$this->value}.name");
    }

    public function text(): string
    {
        return __("register.kinds.{$this->value}.text");
    }

    public function icon(): string
    {
        return match ($this) {
            self::Merchant => 'package',
            self::Factory => 'factory',
            self::Carrier => 'truck',
            self::Broker => 'file-text',
            self::Driver => 'user',
        };
    }

    /** @return list<self> without drivers while their app is closed */
    public static function offered(): array
    {
        return config('sarh.features.driver_app') ? self::cases() : [self::Merchant, self::Factory, self::Carrier, self::Broker];
    }

    /** @return array<string, string> */
    public static function options(): array
    {
        return array_combine(array_column(self::offered(), 'value'), array_map(fn (self $kind): string => $kind->label(), self::offered()));
    }

    /** One that is offered, from a link or a select. */
    public static function read(mixed $value): ?self
    {
        $kind = is_string($value) ? self::tryFrom($value) : null;

        return in_array($kind, self::offered(), true) ? $kind : null;
    }
}
