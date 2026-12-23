<?php

namespace App\Certificates;

use App\Enums\CertificateBasis;
use App\Enums\CertificateProblem as Problem;
use App\Enums\CertificateStatus;
use App\Enums\ShipmentPaperKind;
use App\Models\CertificateSeal;
use App\Models\LoadingCertificate;
use App\Models\Shipment;
use App\Settings\LogisticsSettings;
use App\Support\Digits;
use App\Support\PersonName;
use Illuminate\Support\Carbon;

/** Holds a certificate against the trip, the truck, the other certificates and the driver's photo. */
final class CertificateChecks
{
    /** Kilograms in a litre of anything we carry, for products without a range of their own. */
    private const DENSITY = [0.5, 2.0];

    public function __construct(private readonly LogisticsSettings $settings) {}

    /** @return list<Problem> */
    public function problems(Shipment $shipment, CertificateFacts $facts, CertificateBasis $basis): array
    {
        $found = [
            ...$this->number($shipment, $facts),
            ...$this->day($shipment, $facts),
            ...$this->amounts($shipment, $facts),
            ...$this->identity($shipment, $facts),
            ...$this->seals($shipment, $facts),
        ];
        $photo = $shipment->paper(ShipmentPaperKind::Certificate);

        if ($photo && $basis === CertificateBasis::Photo && ($photo->problems ?? []) !== []) {
            $found[] = Problem::PhotoUnclear;
        }
        if ($photo && $basis !== CertificateBasis::Photo && $facts->differences(CertificateFacts::fromPhoto($photo)) !== []) {
            $found[] = Problem::PhotoDiffers;
        }

        return $found;
    }

    /** @return list<Problem> */
    private function number(Shipment $shipment, CertificateFacts $facts): array
    {
        if ($facts->number === null) {
            return [Problem::NumberMissing];
        }

        $used = LoadingCertificate::query()->where('issuer', $shipment->issuer())->where('certificate_no', $facts->number)
            ->where('status', CertificateStatus::Confirmed)->where('shipment_id', '!=', $shipment->id)->exists();

        return $used ? [Problem::NumberUsed] : [];
    }

    /** @return list<Problem> */
    private function day(Shipment $shipment, CertificateFacts $facts): array
    {
        if ($facts->issuedOn === null) {
            return [Problem::DateMissing];
        }

        $tz = (string) config('sarh.display_timezone');

        return match (true) {
            $facts->issuedOn > Carbon::now($tz)->toDateString() => [Problem::DateFuture],
            // A day of grace: some trips are entered here after the truck was sent.
            $shipment->assigned_at && $facts->issuedOn < $shipment->assigned_at->copy()->setTimezone($tz)->subDay()->toDateString() => [Problem::DateEarly],
            default => [],
        };
    }

    /** @return list<Problem> */
    private function amounts(Shipment $shipment, CertificateFacts $facts): array
    {
        $found = [];
        $tank = $shipment->vehicle?->tank_capacity_l;

        if ($facts->netKg === null) {
            $found[] = Problem::WeightMissing;
        } elseif (abs($facts->netKg - $shipment->planned_kg) > $shipment->planned_kg * $this->settings->weight_far_percent / 100) {
            $found[] = Problem::WeightFar;
        }

        if ($facts->netKg !== null && $facts->volumeL !== null) {
            $density = $facts->netKg / $facts->volumeL;
            $min = (float) ($shipment->product->density_min ?? self::DENSITY[0]);
            $max = (float) ($shipment->product->density_max ?? self::DENSITY[1]);

            if ($density < $min || $density > $max) {
                $found[] = Problem::Density;
            }
        }

        if ($facts->volumeL !== null && $tank !== null && $facts->volumeL > $tank) {
            $found[] = Problem::OverTank;
        }

        return $found;
    }

    /** @return list<Problem> the right driver, truck and product */
    private function identity(Shipment $shipment, CertificateFacts $facts): array
    {
        $found = [];

        if ($facts->driverName !== null && $shipment->driver?->full_name && ! PersonName::alike($facts->driverName, $shipment->driver->full_name)) {
            $found[] = Problem::Driver;
        }
        if ($facts->plate !== null && ! self::samePlate($facts->plate, $shipment)) {
            $found[] = Problem::Plate;
        }
        if ($facts->product !== null && ! self::sameGrade($facts->product, $shipment)) {
            $found[] = Problem::Product;
        }

        return $found;
    }

    /** @return list<Problem> */
    private function seals(Shipment $shipment, CertificateFacts $facts): array
    {
        if ($facts->seals === []) {
            // A volume means a tank, and a tank is sealed.
            return $facts->volumeL !== null ? [Problem::SealsMissing] : [];
        }
        if (count(array_unique($facts->seals)) !== count($facts->seals)) {
            return [Problem::SealsRepeated];
        }

        $used = CertificateSeal::query()->where('issuer', $shipment->issuer())->whereIn('seal_no', $facts->seals)
            ->whereHas('certificate', fn ($certificate) => $certificate->where('shipment_id', '!=', $shipment->id))->exists();

        return $used ? [Problem::SealUsed] : [];
    }

    /** The long number decides. The letter and the governorate are often left out, or in a column of their own. */
    public static function samePlate(string $written, Shipment $shipment): bool
    {
        $number = $shipment->vehicle->plate_number ?? null;

        if ($number === null) {
            return true;
        }

        preg_match_all('/\d+/', Digits::latin($written), $numbers);

        $number = ltrim(Digits::latin($number), '0');
        $theirs = array_map(fn (string $n): string => ltrim($n, '0'), $numbers[0]);

        // Two digits beside a longer number are the governorate, "11 أ 54321", also when a truck has the number 11.
        return in_array($number, $theirs, true) && (strlen($number) > 2 || max(array_map(strlen(...), $theirs)) <= 2);
    }

    /** "قير 60/70" fits Bitumen 60/70: the grade's numbers decide, and words alone prove nothing. */
    private static function sameGrade(string $written, Shipment $shipment): bool
    {
        $numbers = function (string $text): array {
            preg_match_all('/\d+/', Digits::latin($text), $found);

            return $found[0];
        };
        $product = $shipment->product;
        $ours = $numbers((string) ($product->grade_code ?: $product->localized('name')->text));
        $theirs = $numbers($written);

        return $ours === [] || $theirs === [] || array_diff($ours, $theirs) === [];
    }
}
