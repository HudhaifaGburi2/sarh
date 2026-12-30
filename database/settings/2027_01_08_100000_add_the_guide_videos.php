<?php

use Spatie\LaravelSettings\Migrations\SettingsMigration;

/** The "how to order" videos of the bot, language => path (ADR 0033). */
return new class extends SettingsMigration
{
    public function up(): void
    {
        $this->migrator->add('bot.guide_videos', []);
    }

    public function down(): void
    {
        $this->migrator->delete('bot.guide_videos');
    }
};
