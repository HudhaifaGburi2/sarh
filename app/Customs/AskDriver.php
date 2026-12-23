<?php

namespace App\Customs;

use App\Enums\NewsKind;
use App\Models\CustomsClearance;
use App\Notifications\DriverNews;

/** Asks the driver, in their app, for the photos of their own papers that the customs file still needs. */
final class AskDriver
{
    /** What only the driver can send. */
    public static function canGive(Pack $pack): bool
    {
        return $pack->clearance->shipment->driver_id !== null && $pack->missing()->contains(fn (PackItem $item): bool => $item->kind->isDrivers());
    }

    public function __invoke(CustomsClearance $clearance): bool
    {
        $pack = new Pack($clearance->loadMissing(Pack::RELATIONS));

        if (! self::canGive($pack)) {
            return false;
        }

        $papers = fn (string $locale): string => $pack->missing()->filter(fn (PackItem $item): bool => $item->kind->isDrivers())
            ->map(fn (PackItem $item): string => $item->kind->label($locale))->implode($locale === 'ar' ? '، ' : ', ');
        // At most once a day: pressing the button again does not ring the phone again.
        DriverNews::tell($clearance->shipment->driver, NewsKind::CustomsPapers, '#file', fn (string $locale): array => ['papers' => $papers($locale)], "customs-papers:{$clearance->id}:".now()->toDateString());

        return true;
    }
}
