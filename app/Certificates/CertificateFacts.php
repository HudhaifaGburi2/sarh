<?php

namespace App\Certificates;

use App\Models\ShipmentPaper;
use App\Support\Digits;
use App\Support\TypedDate;
use Carbon\CarbonImmutable;
use Throwable;

/** What a certificate says, whoever says it: the manufacturer's row, our staff, or a photo. */
final readonly class CertificateFacts
{
    /** No truck leaves so many days before or after its certificate: a mistyped year. */
    private const LEAVES_WITHIN_DAYS = 60;

    /**
     * @param  string|null  $issuedOn  Y-m-d
     * @param  list<string>  $seals
     * @param  array<string, string>|null  $raw  the manufacturer's row as it came
     */
    public function __construct(
        public ?string $number = null,
        public ?string $issuedOn = null,
        public ?string $driverName = null,
        public ?string $plate = null,
        public ?string $product = null,
        public ?string $consignee = null,
        public ?int $volumeL = null,
        public ?int $netKg = null,
        public array $seals = [],
        public ?CarbonImmutable $leftAt = null,
        public ?array $raw = null,
    ) {}

    /**
     * Everything as text, in the way it was written.
     *
     * @param  array<string, string>|null  $raw
     */
    public static function fromText(
        ?string $number, ?string $issuedOn, ?string $driverName, ?string $plate, ?string $product, ?string $consignee,
        ?string $volume, ?string $weight, ?string $seals, ?string $leftAt, ?array $raw = null,
    ): self {
        [$number, $issuedOn, $driverName, $plate, $product, $consignee, $volume, $weight, $seals, $leftAt] = array_map(self::visible(...),
            [$number, $issuedOn, $driverName, $plate, $product, $consignee, $volume, $weight, $seals, $leftAt]);
        $text = fn (?string $value, int $length = 190): ?string => ($value = mb_substr(trim((string) $value), 0, $length)) === '' ? null : $value;
        $day = self::day($issuedOn);

        return new self(
            number: self::code((string) $number), issuedOn: $day, driverName: $text($driverName, 160), plate: $text($plate, 60),
            product: $text($product, 120), consignee: $text($consignee), volumeL: Quantity::litres($volume), netKg: Quantity::kg($weight),
            seals: self::sealsIn((string) $seals), leftAt: self::moment((string) $leftAt, $day), raw: $raw,
        );
    }

    /** What a photo says for sure, or with $all also the rows that are doubtful. */
    public static function fromPhoto(ShipmentPaper $paper, bool $all = false): self
    {
        $value = $all ? $paper->values ?? [] : $paper->sureValues();

        return self::fromText(
            $value['certificate_no'] ?? null, $value['issued_on'] ?? null, $value['driver_name'] ?? null, $value['plate'] ?? null, $value['product'] ?? null,
            $value['consignee'] ?? null, $value['volume'] ?? null, $value['weight'] ?? null, $value['seals'] ?? null, $value['left_at'] ?? null,
        );
    }

    /** One spelling of a number people type with spaces, dashes or Arabic digits. */
    public static function code(string $value): ?string
    {
        $code = mb_strtoupper((string) preg_replace('/\s+/u', '', Digits::latin(self::visible($value))));

        return $code === '' ? null : mb_substr($code, 0, 60);
    }

    /** @return list<string> "4471 / 4472، 4473" to three numbers */
    public static function sealsIn(string $text): array
    {
        $parts = preg_split('~[\s,،;؛/\\\\+|]+~u', Digits::latin($text)) ?: [];

        return array_values(array_filter(array_map(self::code(...), $parts), fn (?string $seal): bool => $seal !== null && preg_match('/\d/', $seal) === 1));
    }

    /** Without the signs nobody sees: copied Arabic text carries marks for its direction. */
    private static function visible(?string $text): string
    {
        return (string) preg_replace('/\p{Cf}+/u', '', (string) $text);
    }

    /** As TypedDate reads it, also with a time beside it, or as "23/12/26": a certificate is of these years. */
    private static function day(string $text): ?string
    {
        $text = (string) preg_replace('/\d{1,2}:\d{2}(?::\d{2}(?:\.\d+)?)?/', ' ', Digits::latin($text));

        return TypedDate::parse($text)
            ?? (preg_match('~^\D*(\d{1,2}\s*[/\-.\\\\]\s*\d{1,2}\s*[/\-.\\\\]\s*)(\d{2})\D*$~u', $text, $m) ? TypedDate::parse("{$m[1]}20{$m[2]}") : null);
    }

    /** "14:30" on the certificate's day, or a full date and time, in the office's time. */
    private static function moment(string $text, ?string $day): ?CarbonImmutable
    {
        $text = trim(Digits::latin($text));
        $date = self::day($text) ?? $day;

        // The word for morning or evening stands after the time or before it: "2:30 م", "مساءً 2:30".
        if (! $date || ! preg_match('/(?:(?<![\p{L}\p{N}])(صباح|مساء|ص|م)\p{M}*ا?\p{M}*\s*)?(\d{1,2}):(\d{2})(?::\d{2}(?:\.\d+)?)?\s*(am|pm|a\.m|p\.m|ص|م)?/iu', $text, $m)) {
            return null;
        }

        [, $before, $hour, $minutes] = $m;
        $hour = match (mb_strtolower(($m[4] ?? '') ?: $before)) {
            'pm', 'p.m', 'م', 'مساء' => (int) $hour % 12 + 12,
            'am', 'a.m', 'ص', 'صباح' => (int) $hour % 12,
            default => (int) $hour,
        };

        // "24:00" ends the day. "25:99" is a mistake, not two o'clock tomorrow.
        if ($minutes > 59 || $hour > 23 && "{$hour}:{$minutes}" !== '24:00') {
            return null;
        }

        try {
            $at = CarbonImmutable::createFromFormat('!Y-m-d H:i', sprintf('%s %02d:%s', $date, $hour, $minutes), (string) config('sarh.display_timezone'))->utc();

            return abs($at->diffInDays($day ?? now())) <= self::LEAVES_WITHIN_DAYS ? $at : null;
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * Where two say different things about the same certificate. A value only one of them has is
     * no difference.
     *
     * @return list<string>
     */
    public function differences(self $other): array
    {
        // "B-12/26" and "B 12 26": a reader or a person may leave the signs out.
        $bare = fn (?string $code): ?string => $code === null ? null : preg_replace('/[^\p{L}\p{N}]+/u', '', $code);
        $sorted = function (array $seals) use ($bare): array {
            $seals = array_map($bare, $seals);
            sort($seals);

            return $seals;
        };
        $pairs = [
            'number' => [$bare($this->number), $bare($other->number)],
            'issued_on' => [$this->issuedOn, $other->issuedOn],
            'net_kg' => [$this->netKg, $other->netKg],
            'volume_l' => [$this->volumeL, $other->volumeL],
            'seals' => [$sorted($this->seals) ?: null, $sorted($other->seals) ?: null],
        ];

        return array_keys(array_filter($pairs, fn (array $pair): bool => $pair[0] !== null && $pair[1] !== null && $pair[0] !== $pair[1]));
    }
}
