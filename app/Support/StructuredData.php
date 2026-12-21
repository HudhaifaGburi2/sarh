<?php

namespace App\Support;

use App\Models\Media;
use App\Models\Product;
use App\Models\ProductSpec;
use App\Settings\SalesSettings;
use App\Settings\SiteSettings;

/**
 * schema.org data for search engines (JSON-LD): the company on every page, each grade as a
 * Product, breadcrumbs, and the office as a LocalBusiness on the contact page. Only facts
 * the site already shows: no prices (quotations only), ratings or invented figures.
 */
final class StructuredData
{
    /** @return array<string, mixed> */
    public static function organization(?string $locale = null): array
    {
        $locale ??= app()->getLocale();
        $other = collect(Locales::codes())->first(fn (string $code): bool => $code !== $locale);
        $site = app(SiteSettings::class);
        $sales = app(SalesSettings::class);

        return self::clean([
            '@context' => 'https://schema.org',
            '@type' => 'Organization',
            '@id' => url('/').'/#organization',
            'name' => config("sarh.short_name.{$locale}"),
            'legalName' => config("sarh.legal_name.{$locale}"),
            'alternateName' => $other ? [config("sarh.short_name.{$other}"), config("sarh.legal_name.{$other}")] : null,
            'url' => url($locale),
            'logo' => asset('icon-512.png'),
            'slogan' => config("sarh.tagline.{$locale}"),
            'address' => self::address($site, $locale),
            'contactPoint' => self::clean([
                '@type' => 'ContactPoint',
                'contactType' => 'sales',
                'telephone' => $sales->whatsapp_number_e164 ?: $site->phone_e164,
                'email' => $sales->sales_email,
                'availableLanguage' => ['Arabic', 'English'],
            ]),
            'sameAs' => array_values(array_filter($site->social)) ?: null,
        ]);
    }

    /**
     * A grade: name, summary, photos, category, the company as brand, the standard, origin
     * and every spec as a PropertyValue (min and max kept as numbers). Load the grade with
     * its category, media and specs.
     *
     * @return array<string, mixed>
     */
    public static function product(Product $grade, ?string $locale = null): array
    {
        $locale ??= app()->getLocale();
        $properties = $grade->specs->map(fn (ProductSpec $spec): array => self::property($spec, $locale));

        if (filled($grade->standard)) {
            $properties->prepend(['@type' => 'PropertyValue', 'name' => __('catalogue.grade.standard', [], $locale), 'value' => $grade->standard]);
        }

        return self::clean([
            '@context' => 'https://schema.org',
            '@type' => 'Product',
            'name' => $grade->localized('name', $locale)->text,
            'description' => $grade->localized('summary', $locale)->text ?: null,
            'sku' => $grade->grade_code,
            'url' => $grade->publicUrl($locale),
            'image' => $grade->photos()->take(6)->map(fn (Media $photo): string => $photo->getAvailableUrl(['large-jpg', 'card-jpg']))->values()->all() ?: null,
            'category' => $grade->category->localized('name', $locale)->text,
            'brand' => ['@type' => 'Brand', 'name' => config("sarh.short_name.{$locale}")],
            'countryOfOrigin' => $grade->localized('origin', $locale)->text ?: null,
            'additionalProperty' => $properties->values()->all() ?: null,
        ]);
    }

    /**
     * The trail as a BreadcrumbList; the last item is the current page.
     *
     * @param  list<array{label: string, url?: string|null}>  $trail
     * @return array<string, mixed>
     */
    public static function breadcrumbs(array $trail): array
    {
        return [
            '@context' => 'https://schema.org',
            '@type' => 'BreadcrumbList',
            'itemListElement' => collect($trail)->values()->map(fn (array $crumb, int $i): array => [
                '@type' => 'ListItem',
                'position' => $i + 1,
                'name' => $crumb['label'],
                'item' => $crumb['url'] ?? url()->current(),
            ])->all(),
        ];
    }

    /** @return array<string, mixed> */
    public static function localBusiness(?string $locale = null): array
    {
        $locale ??= app()->getLocale();
        $site = app(SiteSettings::class);

        return self::clean([
            '@context' => 'https://schema.org',
            '@type' => 'LocalBusiness',
            '@id' => url('/').'/#office',
            'name' => config("sarh.short_name.{$locale}"),
            'parentOrganization' => ['@id' => url('/').'/#organization'],
            'url' => url()->current(),
            'image' => asset('icon-512.png'),
            'address' => self::address($site, $locale),
            'geo' => ['@type' => 'GeoCoordinates', 'latitude' => $site->office_latitude, 'longitude' => $site->office_longitude],
            'hasMap' => $site->mapLink(),
            'telephone' => $site->publicPhone(),
            'email' => app(SalesSettings::class)->sales_email,
            'areaServed' => 'IQ',
        ]);
    }

    /**
     * JSON for a <script type="application/ld+json">: "</script>" inside a value cannot close it.
     *
     * @param  array<string, mixed>  $data
     */
    public static function encode(array $data): string
    {
        return (string) json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP);
    }

    /** @return array<string, mixed>|null */
    private static function address(SiteSettings $site, string $locale): ?array
    {
        $address = $site->address($locale);

        return $address === '' ? null : ['@type' => 'PostalAddress', 'streetAddress' => $address, 'addressCountry' => 'IQ'];
    }

    /** @return array<string, mixed> */
    private static function property(ProductSpec $spec, string $locale): array
    {
        $text = $spec->getTranslation('value_text', $locale);
        $single = $spec->value_min !== null && $spec->value_min === $spec->value_max;

        return self::clean([
            '@type' => 'PropertyValue',
            'name' => $spec->definition?->getTranslation('label', $locale),
            'value' => filled($text) ? $text : ($single ? $spec->value_min : null),
            'minValue' => filled($text) || $single ? null : $spec->value_min,
            'maxValue' => filled($text) || $single ? null : $spec->value_max,
            'unitText' => filled($text) ? null : $spec->definition?->unit,
            'measurementTechnique' => $spec->definition?->test_method,
            'description' => $spec->is_typical ? __('catalogue.spec.typical', [], $locale) : null,
        ]);
    }

    /**
     * Drop empty values, so no "name": null reaches the page.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private static function clean(array $data): array
    {
        return array_filter($data, fn (mixed $value): bool => $value !== null && $value !== '' && $value !== []);
    }
}
