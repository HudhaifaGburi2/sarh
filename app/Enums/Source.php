<?php

namespace App\Enums;

/** The door an action came through. Every door calls the same actions (ADR 0012). */
enum Source: string
{
    case App = 'app';            // the driver app
    case Admin = 'admin';        // our staff
    case Company = 'company';    // a merchant's, a cargo company's or a manufacturer's page
    case WhatsApp = 'whatsapp';
    case Excel = 'excel';
    case Api = 'api';            // a partner's system
    case System = 'system';      // the schedule

    /** Our staff, or the company they drive for: they decide for the driver, who is then told. */
    public function decidesForDriver(): bool
    {
        return $this === self::Admin || $this === self::Company;
    }

    public function label(?string $locale = null): string
    {
        return __("shipments.source.{$this->value}", [], $locale);
    }
}
