<?php

namespace App\Enums;

/**
 * The names under which markets buy bitumen of penetration 60/70, the only bitumen the company sells (ADR 0024,
 * with the sources). They overlap but are measured in different ways, so a name is what the client asks for,
 * never a promise: the test certificate says which standards a cargo meets.
 */
enum BitumenGrade: string
{
    case Astm = '60_70';
    case Viscosity = 'vg_30';
    case Performance = 'pg_64_22';
    case European = '50_70';
    case Chinese = 'cn_70';
    case Russian = 'bnd_50_70';
    case Vietnamese = 'tcvn_60_70';
    case Thai = 'ac_60_70';

    /** Known everywhere, so offered to everyone. The others only to their own market. */
    private const GLOBAL = [self::Astm, self::Viscosity, self::Performance, self::European];

    /** The name for offers and staff. */
    public function code(): string
    {
        return match ($this) {
            self::Astm, self::Vietnamese => '60/70',
            self::Viscosity => 'VG 30',
            self::Performance => 'PG 64-22',
            self::European => '50/70',
            self::Chinese => '70# A',
            self::Russian => 'BND 50/70',
            self::Thai => 'AC 60/70',
        };
    }

    /** As the market itself writes it. */
    public function title(string $language): string
    {
        return match (true) {
            $this === self::Chinese && $language === 'zh' => 'A级70号沥青',
            $this === self::Russian && $language === 'ru' => 'БНД 50/70',
            $this === self::European && $language === 'tr' => 'B 50/70',
            default => $this->code(),
        };
    }

    public function standard(): string
    {
        return match ($this) {
            self::Astm => 'ASTM D946',
            self::Viscosity => 'IS 73',
            self::Performance => 'AASHTO M 320',
            self::European => 'EN 12591',
            self::Chinese => 'JTG F40',
            self::Russian => 'GOST 33133',
            self::Vietnamese => 'TCVN 7493',
            self::Thai => 'TIS 851',
        };
    }

    /** The country whose own standard it is, for the line below the name. */
    public function country(): ?string
    {
        return match ($this) {
            self::Viscosity => 'IND',
            self::Performance => 'USA',
            self::Chinese => 'CHN',
            self::Vietnamese => 'VNM',
            self::Thai => 'THA',
            default => null,
        };
    }

    /**
     * What to offer: the names of the language they chose and of their country first, then the ones known everywhere.
     *
     * @return list<self>
     */
    public static function for(?string $country, string $language): array
    {
        $theirs = [match ($language) {
            'hi' => self::Viscosity,
            'zh' => self::Chinese,
            'vi' => self::Vietnamese,
            'th' => self::Thai,
            'ru' => self::Russian,
            'tr', 'fr' => self::European,
            default => null,
        }, self::ofCountry($country)];

        return array_values(array_unique([...array_filter($theirs), ...self::GLOBAL], SORT_REGULAR));
    }

    /** "vg30", "PG 64-22", "60/70" or "70号" in what someone wrote. */
    public static function named(string $text): ?self
    {
        $plain = (string) preg_replace('/[\s\/\-_.–—]+/u', '', mb_strtolower(strtr($text, ['٠' => '0', '٤' => '4', '٥' => '5', '٦' => '6', '٧' => '7', '٢' => '2', '٣' => '3'])));

        return match (true) {
            (bool) preg_match('/vg30(?!\d)/', $plain) => self::Viscosity,
            (bool) preg_match('/pg6422(?!\d)/', $plain) => self::Performance,
            (bool) preg_match('/(бнд|bnd)5070(?!\d)/u', $plain) => self::Russian,
            (bool) preg_match('/(?<!\d)70(号|#)/u', $plain) => self::Chinese,
            (bool) preg_match('/ac6070(?!\d)/', $plain) => self::Thai,
            (bool) preg_match('/(?<!\d)5070(?!\d)/', $plain) => self::European,
            (bool) preg_match('/(?<!\d)6070(?!\d)/', $plain) => self::Astm,
            default => null,
        };
    }

    private static function ofCountry(?string $country): ?self
    {
        return match (true) {
            $country === 'IND' => self::Viscosity,
            $country === 'CHN' => self::Chinese,
            $country === 'VNM' => self::Vietnamese,
            $country === 'THA' => self::Thai,
            $country === 'USA' => self::Performance,
            // Who adopted GOST 33133.
            in_array($country, ['RUS', 'ARM', 'AZE', 'BLR', 'KAZ', 'KGZ', 'TJK', 'UZB'], true) => self::Russian,
            // The European standard, also in Turkey; South Africa names its grade the same.
            in_array($country, ['TUR', 'ZAF', 'GBR', 'CHE', 'NOR', 'AUT', 'BEL', 'BGR', 'HRV', 'CYP', 'CZE', 'DNK', 'EST', 'FIN', 'FRA', 'DEU', 'GRC', 'HUN', 'IRL', 'ITA', 'LVA', 'LTU', 'LUX', 'MLT', 'NLD', 'POL', 'PRT', 'ROU', 'SVK', 'SVN', 'ESP', 'SWE'], true) => self::European,
            default => null,
        };
    }
}
