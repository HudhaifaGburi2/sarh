<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/** Why points were added or taken. */
enum PointReason: string implements HasLabel
{
    // For a trip, once each, when the office closes it
    case TripHome = 'trip_home';
    case TripAbroad = 'trip_abroad';
    case CleanTrip = 'clean_trip';
    case HolidayTrip = 'holiday_trip';
    case Invite = 'invite';
    // For a reward
    case Reward = 'reward';
    case GivenBack = 'given_back';
    // By our staff, with a note
    case Correction = 'correction';

    /** @return list<self> those with a number of points in the settings */
    public static function earned(): array
    {
        return [self::TripHome, self::TripAbroad, self::CleanTrip, self::HolidayTrip, self::Invite];
    }

    public function getLabel(): string
    {
        return $this->label();
    }

    public function label(?string $locale = null): string
    {
        return __("loyalty.reason.{$this->value}", [], $locale);
    }
}
