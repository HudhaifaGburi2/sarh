<?php

/*
 * mcamara/laravel-localization. Arabic is the default and is always in the URL
 * (/ar), English is a full equal version (/en). Slugs are Latin in both locales,
 * so routes are not translated.
 */
return [

    'supportedLocales' => [
        'ar' => ['name' => 'Arabic', 'script' => 'Arab', 'native' => 'العربية', 'regional' => 'ar_IQ', 'dir' => 'rtl'],
        'en' => ['name' => 'English', 'script' => 'Latn', 'native' => 'English', 'regional' => 'en_GB', 'dir' => 'ltr'],
    ],

    // Root "/" always goes to /ar. Browser language does not override the brand default.
    'useAcceptLanguageHeader' => false,

    'hideDefaultLocaleInURL' => false,

    'localesOrder' => ['ar', 'en'],

    'localesMapping' => [],

    'utf8suffix' => env('LARAVELLOCALIZATION_UTF8SUFFIX', '.UTF-8'),

    // Never prefix or redirect these paths.
    'urlsIgnored' => ['/admin*', '/livewire*', '/up', '/m/*', '/build/*', '/storage/*'],

    'httpMethodsIgnored' => ['POST', 'PUT', 'PATCH', 'DELETE'],
];
