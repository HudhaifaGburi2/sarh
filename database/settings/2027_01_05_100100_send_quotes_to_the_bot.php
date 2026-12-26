<?php

use Spatie\LaravelSettings\Migrations\SettingsMigration;

/** The owner's choice (2026-12-26): a request from the website goes on with the bot, as soon as the bot is live. */
return new class extends SettingsMigration
{
    public function up(): void
    {
        $this->migrator->add('sales.quotes_to_bot', true);
    }

    public function down(): void
    {
        $this->migrator->deleteIfExists('sales.quotes_to_bot');
    }
};
