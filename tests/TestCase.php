<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Mcamara\LaravelLocalization\LaravelLocalization;

abstract class TestCase extends BaseTestCase
{
    /**
     * mcamara/laravel-localization fixes the URL prefix when the app boots, before
     * any request exists. Reboot the application with the locale under test.
     */
    protected function refreshApplicationWithLocale(string $locale): void
    {
        // setUp() re-runs beforeEach hooks that may call this again: stop there.
        if (getenv(LaravelLocalization::ENV_ROUTE_KEY) === $locale) {
            return;
        }

        $this->tearDown();
        putenv(LaravelLocalization::ENV_ROUTE_KEY.'='.$locale);
        $this->setUp();
    }

    protected function tearDown(): void
    {
        putenv(LaravelLocalization::ENV_ROUTE_KEY);
        parent::tearDown();
    }
}
