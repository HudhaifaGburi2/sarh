<?php

/*
 * Company facts and phase flags. Values marked "placeholder" are not confirmed yet
 * (see docs/website-build-prompt-and-vision.md, C4). In step 3 the editable ones move
 * into spatie/laravel-settings so staff can change them in /admin; this file then
 * only provides defaults.
 */
return [

    'legal_name' => [
        'ar' => 'شركة صرح الأفق للتجارة العامة والاستيراد والتصدير محدودة المسؤولية',
        'en' => 'Sarh Al-Ofuq General Trading, Import & Export LLC',
    ],

    'short_name' => [
        'ar' => 'صرح الأفق',
        'en' => 'Sarh Al-Ofuq',
    ],

    'tagline' => [
        'ar' => 'نحو أفقٍ أرحب',
        'en' => 'Toward a wider horizon',
    ],

    // Placeholder until the domain is confirmed.
    'domain' => env('SARH_DOMAIN', 'sarhalofuq.com'),

    // E.164 with "+". Empty means "not configured": WhatsApp buttons fall back to the contact page.
    'whatsapp_e164' => env('SARH_WHATSAPP_E164'),
    'phone_e164' => env('SARH_PHONE_E164'),
    'sales_email' => env('SARH_SALES_EMAIL'),

    // Cloudflare Turnstile on the quote form. PLACEHOLDER: empty keys turn the check off
    // (local development and tests); set both on staging and production.
    'turnstile' => [
        'site_key' => env('SARH_TURNSTILE_SITE_KEY'),
        'secret' => env('SARH_TURNSTILE_SECRET'),
    ],

    // Whether search engines may index the site: robots.txt and a site-wide noindex follow it.
    // Unset or empty: on in production only. Staging that runs as production sets it to false.
    // (env() returns '' for "SARH_INDEXABLE=", not the default, hence the explicit check.)
    'indexable' => in_array(env('SARH_INDEXABLE'), [null, ''], true)
        ? env('APP_ENV') === 'production'
        : (bool) env('SARH_INDEXABLE'),

    // Cookieless, self-hosted analytics on the public site (never the admin). PLACEHOLDER:
    // off while the script URL is empty. provider: umami or plausible; site_id: Umami's
    // website id, or the domain registered in Plausible.
    'analytics' => [
        'provider' => env('SARH_ANALYTICS_PROVIDER', 'umami'),
        'script' => env('SARH_ANALYTICS_SCRIPT'),
        'site_id' => env('SARH_ANALYTICS_SITE_ID'),
    ],

    // Commercial registration number; the footer slot stays hidden while empty.
    'cr_number' => env('SARH_CR_NUMBER'),

    'office' => [
        'city' => ['ar' => 'بغداد، العراق', 'en' => 'Baghdad, Iraq'],
        'hours' => ['ar' => 'الأحد إلى الخميس، 9:00 إلى 17:00 بتوقيت بغداد', 'en' => 'Sunday to Thursday, 9:00 to 17:00 Baghdad time'],
    ],

    // Shown in the footer only when set.
    'social' => [
        'linkedin' => env('SARH_SOCIAL_LINKEDIN'),
        'x' => env('SARH_SOCIAL_X'),
        'instagram' => env('SARH_SOCIAL_INSTAGRAM'),
        'facebook' => env('SARH_SOCIAL_FACEBOOK'),
    ],

    'display_timezone' => env('APP_DISPLAY_TIMEZONE', 'Asia/Baghdad'),

    'features' => [
        'client_portal' => (bool) env('SARH_FEATURE_CLIENT_PORTAL', false),
        'price_board' => (bool) env('SARH_FEATURE_PRICE_BOARD', false),
    ],

    // Staff roles (spatie/laravel-permission). Owner and admin must use two-factor sign-in.
    'staff_roles' => ['owner', 'admin', 'sales', 'editor'],
    'mfa_required_roles' => ['owner', 'admin'],

    // Local development only: DatabaseSeeder creates this owner when APP_ENV=local and a password is set.
    'seed_owner' => [
        'email' => env('SARH_SEED_OWNER_EMAIL', 'owner@sarh.test'),
        'password' => env('SARH_SEED_OWNER_PASSWORD'),
    ],
];
