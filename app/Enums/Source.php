<?php

namespace App\Enums;

/** The door an action came through. Every door calls the same actions (ADR 0012). */
enum Source: string
{
    case App = 'app';            // the driver app
    case Admin = 'admin';        // our staff
    case Company = 'company';    // a cargo company's or manufacturer's page
    case WhatsApp = 'whatsapp';
    case Excel = 'excel';
    case Api = 'api';            // a partner's system
    case System = 'system';      // the schedule

    public function label(?string $locale = null): string
    {
        return __("shipments.source.{$this->value}", [], $locale);
    }
}
