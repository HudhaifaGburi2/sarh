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

    // Product divisions for the home page until the public pages read the catalogue
    // tables (delivery step 4).
    // Keys match the [data-product] themes in resources/css/tokens.css.
    'divisions' => [
        'bitumen' => [
            'name' => ['ar' => 'البيتومين', 'en' => 'Bitumen'],
            'line' => ['ar' => 'درجات الاختراق والإسفلت السائل، بالبراميل أو سائباً.', 'en' => 'Penetration grades and cutbacks, in drums or bulk.'],
            'grades' => ['60/70', '80/100', '40/50'],
        ],
        'sulfur' => [
            'name' => ['ar' => 'الكبريت', 'en' => 'Sulfur'],
            'line' => ['ar' => 'كبريت حبيبي وكتلي بنقاوة عالية للصناعة والزراعة.', 'en' => 'Granular and lump sulfur of high purity for industry and agriculture.'],
            'grades' => ['Granular', 'Lump', 'Powder'],
        ],
        'energy' => [
            'name' => ['ar' => 'المنتجات النفطية', 'en' => 'Petroleum products'],
            'line' => ['ar' => 'زيت الوقود والزيوت الأساسية وشمع البارافين للمصانع ومحطات الطاقة.', 'en' => 'Fuel oil, base oils and paraffin wax for plants and power stations.'],
            'grades' => ['Fuel oil', 'Base oil', 'Paraffin wax'],
        ],
    ],
];
