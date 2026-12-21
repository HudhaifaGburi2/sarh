<?php

namespace App\Settings;

use Spatie\LaravelSettings\Settings;

/**
 * Company and contact details shown on the site, edited in the admin (Settings › Company).
 * The first values come from config/sarh.php and its SARH_* environment values.
 */
class SiteSettings extends Settings
{
    /** Office phone, E.164 with "+"; null hides it. */
    public ?string $phone_e164;

    /** @var array<string, string> office address per locale */
    public array $office_address;

    /** @var array<string, string> opening hours per locale */
    public array $office_hours;

    /** The office on the contact page's map, and the link that opens it in Google Maps. */
    public float $office_latitude;

    public float $office_longitude;

    public ?string $map_url;

    /** Commercial registration number; the footer slot stays hidden while empty. */
    public ?string $cr_number;

    /** @var array<string, string> network (linkedin, x, instagram, facebook) => profile URL */
    public array $social;

    /**
     * Figures for the stat row; hidden while empty. Only figures the company stands behind.
     * Each: value (number), suffix (optional, such as +), label (ar, en). The shapes below are
     * for Larastan only: spatie/laravel-settings reads the plain var tag to cast values, and
     * cannot parse array shapes.
     *
     * @phpstan-var list<array{value: int|float|string, suffix?: string|null, label: array<string, string>}>
     */
    public array $stats;

    /**
     * Inspection partners and certification bodies for the logo strip: only those with a
     * signed relationship. Each: name, url (optional), logo (optional, a path on the public disk).
     *
     * @phpstan-var list<array{name: string, url?: string|null, logo?: string|null}>
     */
    public array $partners;

    public static function group(): string
    {
        return 'site';
    }

    /** @return list<array{value: float, decimals: int, suffix: string, label: string}> */
    public function statsFor(string $locale): array
    {
        return collect($this->stats)
            ->filter(fn (array $stat): bool => is_numeric($stat['value']) && filled($stat['label'][$locale] ?? $stat['label']['ar'] ?? null))
            ->map(fn (array $stat): array => [
                'value' => (float) $stat['value'],
                'decimals' => str_contains((string) $stat['value'], '.') ? strlen(substr(strrchr((string) $stat['value'], '.'), 1)) : 0,
                'suffix' => (string) ($stat['suffix'] ?? ''),
                'label' => (string) ($stat['label'][$locale] ?? '') ?: (string) $stat['label']['ar'],
            ])
            ->values()->all();
    }

    public function address(string $locale): string
    {
        return (string) (($this->office_address[$locale] ?? '') ?: ($this->office_address['ar'] ?? ''));
    }

    public function hours(string $locale): string
    {
        return (string) (($this->office_hours[$locale] ?? '') ?: ($this->office_hours['ar'] ?? ''));
    }

    /**
     * The phone number shown on the site: the office phone, else the sales WhatsApp number
     * (Settings › Sales), so setting only WhatsApp fills the footer and contact page too.
     * Null when neither is set: the site then shows no phone line rather than a placeholder.
     */
    public function publicPhone(): ?string
    {
        return $this->phone_e164 ?: (app(SalesSettings::class)->whatsapp_number_e164 ?: null);
    }

    /** Google Maps for the office: the link set in the admin, else a search at its coordinates. */
    public function mapLink(): string
    {
        return $this->map_url ?: "https://www.google.com/maps/search/?api=1&query={$this->office_latitude},{$this->office_longitude}";
    }
}
