<?php

namespace Tests\Support;

use App\Drivers\Reading\PaperNotRead;
use App\Drivers\Reading\PaperReader;
use App\Drivers\Reading\PaperReading;
use App\Enums\DriverDocument;
use App\Enums\ShipmentPaperKind;
use BackedEnum;

/** Answers like reader/ does, without Python or a provider. Every value is invented. */
final class FakePaperReader implements PaperReader
{
    public bool $ready = true;

    public bool $found = true;

    public ?PaperNotRead $failure = null;

    /** @var array<string, string> */
    public array $change = [];

    /** @var array<string, string> */
    public array $problems = [];

    /** @var list<string> */
    public array $asked = [];

    public function isReady(): bool
    {
        return $this->ready;
    }

    public function read(BackedEnum $paper, string $path, string $mimeType): PaperReading
    {
        $this->asked[] = $paper->value;

        if ($this->failure) {
            throw $this->failure;
        }

        $values = match ($paper) {
            DriverDocument::DrivingLicence => self::licence(),
            ShipmentPaperKind::Certificate => self::certificate(),
            ShipmentPaperKind::WeighSlip => self::slip(),
            default => self::form(),
        };

        return new PaperReading($this->found, [...$values, ...array_intersect_key($this->change, $values)], array_intersect_key($this->problems, $values), 'test-model', 10, 20);
    }

    /** @return array<string, string> */
    public static function form(): array
    {
        return [
            'full_name' => 'سائق تجريبي أول المثال', 'birth_date' => '1985-05-05', 'birth_place' => 'البصرة', 'governorate' => 'البصرة / حي بغداد',
            'neighbourhood' => 'م 100 / ز 10 / د 1', 'address' => 'البصرة، شارع المثال', 'ration_card_no' => '000001', 'national_id' => '100000000001',
            'national_id_issuer' => 'دائرة المثال', 'civil_register' => '', 'mother_name' => 'أم تجريبية أولى', 'wife_name' => 'زوجة تجريبية أولى',
            'plate_number' => '90001', 'plate_letter' => 'X', 'plate_region_code' => '11', 'make' => 'فولفو', 'colour' => 'أبيض', 'model_year' => '2001',
            'owner_name' => 'مالك تجريبي ثان', 'chassis_no' => 'TEST0000000000001', 'registration_no' => '0000009', 'registration_expires_on' => now()->addYear()->format('Y-m-d'),
            'phone' => '07700000009', 'residence_address' => 'البصرة', 'residence_card_no' => '00001', 'residence_card_issuer' => 'مكتب المثال',
        ];
    }

    /** @return array<string, string> without the names on it, which depend on the trip */
    public static function certificate(): array
    {
        return [
            'certificate_no' => 'P-7001', 'issued_on' => now('Asia/Baghdad')->format('Y-m-d'), 'driver_name' => '', 'plate' => '', 'region' => '',
            'volume' => '33,000 لتر', 'weight' => '34.0 طن', 'product' => '', 'consignee' => '', 'seals' => '5001 5002 5003 5004', 'left_at' => '',
        ];
    }

    /** @return array<string, string> */
    public static function slip(): array
    {
        return ['slip_no' => '4102', 'weighed_on' => now('Asia/Baghdad')->format('Y-m-d'), 'driver_name' => '', 'plate' => '', 'empty' => '15,200', 'total' => '49,150', 'net' => '33,950'];
    }

    /** @return array<string, string> */
    public static function licence(): array
    {
        return ['licence_no' => 'TEST1234', 'licence_class' => '', 'licence_expires_on' => now()->addYears(2)->format('Y-m-d')];
    }
}
