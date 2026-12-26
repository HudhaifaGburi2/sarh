<?php

use Spatie\LaravelSettings\Migrations\SettingsMigration;

/** The owner's choice (2026-12-26): crude oil is hidden on the website and in the bot until it is ticked in Settings › Sales. */
return new class extends SettingsMigration
{
    public function up(): void
    {
        $this->migrator->add('sales.products_sold', ['bitumen', 'sulfur']);
    }

    public function down(): void
    {
        $this->migrator->deleteIfExists('sales.products_sold');
    }
};
