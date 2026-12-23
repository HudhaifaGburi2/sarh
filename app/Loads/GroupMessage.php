<?php

namespace App\Loads;

use App\Enums\TruckBody;
use App\Models\Load;
use App\Models\Site;
use App\Support\Countries;
use App\Support\Weight;

/**
 * The text staff paste in the drivers' WhatsApp group. No pay in it: only approved drivers
 * see that, after they open the load.
 */
final class GroupMessage
{
    public static function for(Load $load, string $locale = 'ar'): string
    {
        $load->loadMissing(LoadBoard::RELATIONS);

        return implode("\n", array_filter([
            __('loads.group.title', ['number' => $load->id, 'product' => $load->product->localized('name', $locale)->text, 'to' => self::place($load->destination, $locale)], $locale),
            $load->show_total_quantity && $load->total_quantity_kg ? __('loads.group.total', ['tons' => Weight::label($load->total_quantity_kg, $locale)], $locale) : null,
            __('loads.group.loading', ['from' => self::place($load->loadingSite, $locale), 'dates' => self::dates($load, $locale)], $locale),
            $load->truck_body === TruckBody::Flatbed ? __('loads.group.body', ['body' => __('logistics.truck_body.flatbed', [], $locale)], $locale) : null,
            trans_choice('loads.group.trucks', $load->trucks_needed - $load->trucks_taken, [], $locale),
            __('loads.group.link', [], $locale),
            app(GroupLink::class)->to($load, $locale),
        ]));
    }

    /** Opens the load in the driver app, after signing in when needed. */
    public static function url(Load $load, string $locale = 'ar'): string
    {
        return route('driver.app', $locale === 'ar' ? null : $locale).'#load-'.$load->id;
    }

    /** "24 إلى 26 كانون الأول", with the months as they are called in Iraq. */
    public static function dates(Load $load, string $locale): string
    {
        $from = $load->loading_from->locale($locale === 'ar' ? 'ar_IQ' : $locale);
        $to = $load->loading_to->locale($locale === 'ar' ? 'ar_IQ' : $locale);

        return $from->equalTo($to)
            ? $from->translatedFormat('j F')
            : __('loads.dates', ['from' => $from->translatedFormat($from->isSameMonth($to) ? 'j' : 'j F'), 'to' => $to->translatedFormat('j F')], $locale);
    }

    /** A town and a country, never the customer's name. */
    public static function place(Site $site, string $locale): string
    {
        $country = Countries::name($site->country_iso3, $locale);

        return $site->city ? __('loads.town', ['city' => $site->city, 'country' => $country], $locale) : $country;
    }
}
