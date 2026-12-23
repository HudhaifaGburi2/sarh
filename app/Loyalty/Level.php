<?php

namespace App\Loyalty;

/** One level of the program, from the settings. The first one starts at no trips. */
final readonly class Level
{
    public function __construct(
        public int $number,
        private string $nameAr,
        private string $nameEn,
        public int $trips,
        public int $earlyMinutes,
        private ?string $gainAr,
        private ?string $gainEn,
    ) {}

    /** @param array<string, mixed> $data a row of the settings */
    public static function from(int $number, array $data): self
    {
        return new self($number, (string) $data['name_ar'], (string) ($data['name_en'] ?? ''), (int) $data['trips'], (int) ($data['early_minutes'] ?? 0), $data['gain_ar'] ?? null, $data['gain_en'] ?? null);
    }

    public function name(?string $locale = null): string
    {
        return ($locale ?? app()->getLocale()) === 'ar' || $this->nameEn === '' ? $this->nameAr : $this->nameEn;
    }

    /** @return list<string> what it brings, in words; without the head start for a driver who lost it for a while */
    public function gains(?string $locale = null, bool $early = true): array
    {
        $locale ??= app()->getLocale();
        $own = $locale === 'ar' || blank($this->gainEn) ? $this->gainAr : $this->gainEn;

        return array_values(array_filter([
            $early && $this->earlyMinutes > 0 ? trans_choice('loyalty.early', $this->earlyMinutes, [], $locale) : null,
            $own,
        ], filled(...)));
    }
}
