<?php

namespace App\Enums;

/** Why the office should ask after a truck. */
enum TripDelay: string
{
    case NotLoading = 'not_loading';   // its last loading day passed and it has not arrived there
    case Silent = 'silent';            // on the road, and nothing heard for a day (Settings › Loads and trips)

    public function label(?string $locale = null): string
    {
        return __("shipments.delay.{$this->value}", [], $locale);
    }
}
