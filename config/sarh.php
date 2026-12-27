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
        'driver_app' => (bool) env('SARH_FEATURE_DRIVER_APP', false),
        'whatsapp_bot' => (bool) env('SARH_FEATURE_WHATSAPP_BOT', false),
        'price_board' => (bool) env('SARH_FEATURE_PRICE_BOARD', false),
    ],

    // Sign-in by phone for drivers and merchants (ADR 0009). The code goes out through one
    // channel: "whatsapp" (Meta's Cloud API, needs the values below) or "log" (written to
    // the log; never in production) or "chat" (nobody is sent a code: the person asks our
    // WhatsApp bot for it, which needs no approved template). While the channel is not ready, sign-in is closed.
    'phone_login' => [
        'channel' => env('SARH_OTP_CHANNEL', 'whatsapp'),
        'minutes' => 5,
        // A code taken from the bot's chat: they still have to find the page.
        'chat_minutes' => 10,
        'attempts' => 5,
        // A driver signs in with a new code once a month (config/auth.php keeps the cookie as long).
        'days' => 30,
        'per_hour_phone' => 5,
        // High on purpose: a mobile operator puts many drivers behind one address.
        'per_hour_ip' => 60,
        // Every code costs money: a ceiling for the whole site.
        'per_hour_total' => (int) env('SARH_OTP_PER_HOUR', 500),
        // The approved authentication template ("copy code" button), in Arabic and English.
        'template' => env('SARH_WHATSAPP_OTP_TEMPLATE', 'sign_in_code'),
    ],

    // Our number on Meta's WhatsApp Cloud API: sign-in codes and the drivers' bot (ADR 0011).
    'whatsapp' => [
        // "cloud", or "simulator": the bot answers in Admin › Try the bot and nothing
        // is sent. The simulator never works in production.
        'gateway' => env('SARH_WHATSAPP_GATEWAY') ?: 'cloud',
        'version' => env('SARH_WHATSAPP_API_VERSION') ?: 'v25.0',
        'phone_number_id' => env('SARH_WHATSAPP_PHONE_NUMBER_ID'),
        'token' => env('SARH_WHATSAPP_API_TOKEN'),
        // Signs every delivery to /webhooks/whatsapp; without it all are refused.
        'app_secret' => env('SARH_WHATSAPP_APP_SECRET'),
        // Any long random text, the same in Meta's webhook settings.
        'verify_token' => env('SARH_WHATSAPP_VERIFY_TOKEN'),
        // Only to send the message templates for approval (php artisan whatsapp:templates).
        'business_account_id' => env('SARH_WHATSAPP_BUSINESS_ACCOUNT_ID'),
        // What one message costs in Iraq, in USD, and the free replies a month. For the cost
        // report only: Meta's invoice decides. From third-party price lists, December 2026.
        'prices' => ['service' => 0.0079, 'utility' => 0.0079, 'marketing' => 0.0341],
        'free_replies' => 1000,
        // More than this from one chat in ten minutes gets no answer: every answer costs money.
        'per_chat_10_minutes' => 40,
        // All chats together: a ceiling on the cost when many write at once. Then the bot is silent.
        'per_hour_total' => (int) env('SARH_WHATSAPP_PER_HOUR', 3000),
        // Quotation requests from one phone in a day; more than these go to a person.
        'quotes_per_day' => 5,
    ],

    // Reading a driver's paper form and licence from a photo (ADR 0010): reader/ asks the
    // provider and checks the answer with Pydantic. Without a key the photo is
    // kept and the driver types. Every reading costs money, hence the two daily ceilings.
    'reading' => [
        // An OpenRouter key says itself whose it is, whatever the setting beside it.
        'provider' => $readingProvider = str_starts_with((string) env('SARH_READING_API_KEY'), 'sk-or-') ? 'openrouter' : (env('SARH_READING_PROVIDER') ?: 'openrouter'),
        'key' => env('SARH_READING_API_KEY'),
        'model' => env('SARH_READING_MODEL') ?: ($readingProvider === 'claude' ? 'claude-opus-5-6' : 'google/gemini-3.8-flash'),
        'python' => env('SARH_READING_PYTHON') ?: '/opt/reader/bin/python',
        // One request; the provider's library tries a second time on its own.
        'timeout' => 45,
        'per_day_driver' => 10,
        'per_day_total' => (int) env('SARH_READING_PER_DAY', 300),
    ],

    // Drivers are not asked for an answer, or sent new loads, between these hours in Baghdad.
    'quiet_hours' => [22, 7],

    // Pictures under the admin's truck map (ADR 0015). Empty: only the borders, and no request leaves for them.
    'map_tiles' => env('SARH_MAP_TILES', 'https://tile.openstreetmap.org/{z}/{x}/{y}.png'),

    // Countries a driver can say they go to (ISO 3166 alpha-3), in this order.
    'driver_countries' => ['IRQ', 'JOR', 'SYR', 'TUR', 'KWT', 'SAU', 'LBN'],

    // Staff roles (spatie/laravel-permission). Owner and admin must use two-factor sign-in.
    'staff_roles' => ['owner', 'admin', 'sales', 'editor'],
    'mfa_required_roles' => ['owner', 'admin'],

    // Operations (ADR 0008). Who gets the alerts about backups, health checks and the queue.
    // PLACEHOLDER until SARH_OPS_EMAIL is set.
    'ops_email' => env('SARH_OPS_EMAIL') ?: 'ops@'.env('SARH_DOMAIN', 'sarhalofuq.com'),

    // Production stops at the start without a volume at storage/app (docker/entrypoint.sh). false: files go with every release.
    'storage_volume' => (bool) env('SARH_STORAGE_VOLUME', true),

    // Staging: when set, every page asks for this password (user "sarh"), except /up.
    'staging_password' => env('SARH_STAGING_PASSWORD'),

    // Content Security Policy: enforce, report (report-only header) or off.
    'csp' => env('SARH_CSP', 'enforce'),

    // Cloudflare's address ranges (https://www.cloudflare.com/ips/, as of December 2026).
    // A request from one of them carries the visitor's address in CF-Connecting-IP.
    'cloudflare_ips' => [
        '173.245.48.0/20', '103.21.244.0/22', '103.22.200.0/22', '103.31.4.0/22',
        '141.101.64.0/18', '108.162.192.0/18', '190.93.240.0/20', '188.114.96.0/20',
        '197.234.240.0/22', '198.41.128.0/17', '162.158.0.0/15', '104.16.0.0/13',
        '104.24.0.0/14', '172.64.0.0/13', '131.0.72.0/22',
        '2400:cb00::/32', '2606:4700::/32', '2803:f800::/32', '2405:b500::/32',
        '2405:8100::/32', '2a06:98c0::/29', '2c0f:f248::/32',
    ],

    // Local development only: DatabaseSeeder creates this owner when APP_ENV=local and a password is set.
    'seed_owner' => [
        'email' => env('SARH_SEED_OWNER_EMAIL', 'owner@sarh.test'),
        'password' => env('SARH_SEED_OWNER_PASSWORD'),
    ],
];
