<?php

namespace App\Loads;

use App\Enums\DriverStatus;
use App\Enums\LoadAudience;
use App\Enums\OrganizationStatus;
use App\Enums\Refusal;
use App\Enums\ShipmentStatus;
use App\Enums\TrucksBy;
use App\Loyalty\Program;
use App\Models\Driver;
use App\Models\Load;
use App\Models\Shipment;
use App\Permits\Permits;
use App\Support\Origin;
use App\Support\Refused;
use Illuminate\Support\Carbon;

/** May this driver carry this load? One answer for the app, the bot, companies and staff. */
final class Eligibility
{
    /** The first reason against it, or null. */
    public static function refusal(Driver $driver, Load $load, Origin $by): ?Refused
    {
        $driver->loadMissing(['vehicle', 'organization', 'products']);
        $load->loadMissing(['product.category', 'loadingSite', 'destination', 'order']);
        // The trader chose the driver for this product and this road.
        $isTraders = $load->order?->trucks_by === TrucksBy::Trader;

        // Staff speak with the driver first, so what the driver chose in the app does not stop them.
        if (! $by->isStaff()) {
            if ($load->audience === LoadAudience::Chosen && ! $load->chosenDrivers()->whereKey($driver->id)->exists()) {
                return new Refused(Refusal::NotForDriver);
            }
            if (! $isTraders && ! $driver->canCarry($load->product)) {
                return new Refused(Refusal::WrongProduct, ['product' => $load->product->localized('name')->text]);
            }
            if (! $isTraders && ! in_array($load->destination->country_iso3, $driver->destinations(), true)) {
                return new Refused(Refusal::WrongCountry);
            }
            // The higher levels of the loyalty program may take a new load a little earlier.
            if ($load->public_at?->isFuture()) {
                $opens = $load->public_at->copy()->subMinutes(app(Program::class)->standing($driver)->earlyMinutes());

                if ($opens->isFuture()) {
                    return new Refused(Refusal::NotYet, ['time' => $opens->setTimezone((string) config('sarh.display_timezone'))->locale(app()->getLocale() === 'ar' ? 'ar_IQ' : 'en')->translatedFormat('g:i A')]);
                }
            }
        }

        // Without the permit the factory does not let the truck in, whoever sends it.
        if ($refused = Permits::refusal($driver, $load, self::day($load->loading_to)->toDateString())) {
            return $refused;
        }

        // Also for our staff: barrels cannot go in a tank, whoever asks.
        if ($driver->vehicle && $driver->vehicle->body !== $load->truck_body) {
            return new Refused(Refusal::WrongTruck, ['needed' => $load->truck_body->getLabel()]);
        }

        return self::driverRefusal($driver, self::day($load->loading_to), $load->loadingSite->country_iso3 !== $load->destination->country_iso3, $by);
    }

    /** What has to be right about a driver for any trip that loads on $day. */
    public static function driverRefusal(Driver $driver, Carbon $day, bool $abroad, Origin $by): ?Refused
    {
        $driver->loadMissing(['vehicle', 'organization']);

        if ($driver->status !== DriverStatus::Approved || ($driver->organization_id && ($driver->organization?->status !== OrganizationStatus::Approved || $driver->organization->trashed()))) {
            return new Refused(Refusal::NotApproved);
        }
        if (! $driver->vehicle) {
            return new Refused(Refusal::NoTruck);
        }

        // Only the سنوية has to be known; the other papers count when we have their dates.
        foreach ($driver->expiries() as $paper => $expires) {
            if ($expires?->lt($day) && ($abroad || $paper !== 'passport')) {
                return new Refused(Refusal::ExpiredDocument, ['paper' => __("logistics.expiry.{$paper}"), 'date' => $expires->format('Y-m-d')]);
            }
        }

        if (Shipment::query()->whereIn('status', ShipmentStatus::live())->where('driver_id', $driver->id)->exists()) {
            return new Refused(Refusal::Busy);
        }
        if (Shipment::query()->whereIn('status', ShipmentStatus::live())->where('vehicle_id', $driver->vehicle_id)->exists()) {
            return new Refused(Refusal::TruckBusy);
        }

        // The switch in the app is the driver's word to us. Their company, like our staff, asks them itself.
        return $driver->is_available || $by->source->decidesForDriver() ? null : new Refused(Refusal::NotAvailable);
    }

    /** Papers must last until the end of loading, whichever day the truck comes. */
    private static function day(Carbon $lastDay): Carbon
    {
        return $lastDay->max(Carbon::parse(Load::today()));
    }
}
