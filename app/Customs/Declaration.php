<?php

namespace App\Customs;

use App\Loads\GroupMessage;
use App\Models\CustomsClearance;
use App\Models\Shipment;
use App\Support\Countries;

/**
 * What has to be told to customs about a truck, from the records we already have. The broker's
 * page, the Excel sheet in the pack and, one day, a link to the customs' own system all read it here.
 */
final class Declaration
{
    /** What to load for it. */
    public const RELATIONS = ['border', 'broker', 'shipment.product', 'shipment.loadingSite', 'shipment.destination', 'shipment.order.merchant', 'shipment.certificate', 'shipment.driver.privateDetails', 'shipment.vehicle'];

    /** Codes and numbers, which read from left to right in Arabic text too. */
    public const LATIN = ['shipment', 'contract', 'incoterm', 'hs_code', 'net_kg', 'volume_l', 'certificate_no', 'certificate_day', 'seals', 'plate', 'trailer_plate', 'registration_no', 'passport_no', 'licence_no', 'declaration_no'];

    /** The driver's own numbers, for whoever may see them. The privacy page names each of them. */
    private const PRIVATE = ['registration_no', 'driver', 'passport_no', 'licence_no'];

    /**
     * By field, in the order of a declaration; null when we do not know it (yet).
     *
     * @return array<string, string|int|list<string>|null>
     */
    public static function of(CustomsClearance $clearance, string $locale, bool $withDriver = true): array
    {
        $trip = $clearance->shipment;
        $certificate = $trip->certificate?->isConfirmed() ? $trip->certificate : null;
        $order = $trip->order;

        return array_diff_key([
            'shipment' => $trip->tracking_no,
            'direction' => __("customs.direction.{$clearance->direction->value}", [], $locale),
            'border' => $clearance->border->name,
            'exporter' => (string) config("sarh.legal_name.{$locale}"),
            'consignee' => $order->merchant->name ?? $trip->destination->name,
            'country' => Countries::name($trip->destination->country_iso3, $locale),
            'contract' => $order->contract_reference ?? $order?->reference,
            'incoterm' => $order?->incoterm?->value,
            'product' => (string) $trip->product->localized('name', $locale)->text,
            'hs_code' => $trip->product->hs_code,
            'net_kg' => $certificate?->net_kg,
            'volume_l' => $certificate?->volume_l,
            'certificate_no' => $certificate?->certificate_no,
            'certificate_day' => $certificate?->issued_on?->toDateString(),
            'seals' => $certificate->seals ?? [],
            'from' => self::place($trip, 'loadingSite', $locale),
            'to' => self::place($trip, 'destination', $locale),
            'plate' => $trip->plate,
            'trailer_plate' => $trip->trailer_plate,
            'registration_no' => $trip->vehicle?->registration_no,
            'driver' => $trip->driver?->full_name,
            'passport_no' => $trip->driver?->privateDetails?->passport_no,
            'licence_no' => $trip->driver?->privateDetails?->licence_no,
            'declaration_no' => $clearance->declaration_no,
        ], $withDriver ? [] : array_flip(self::PRIVATE));
    }

    /**
     * One of them as people read it.
     *
     * @param  string|int|list<string>|null  $value
     */
    public static function text(string|int|array|null $value): string
    {
        return is_array($value) ? implode(', ', $value) : (is_int($value) ? number_format($value) : (string) $value);
    }

    private static function place(Shipment $trip, string $site, string $locale): string
    {
        return $trip->{$site}->name.' · '.GroupMessage::place($trip->{$site}, $locale);
    }
}
