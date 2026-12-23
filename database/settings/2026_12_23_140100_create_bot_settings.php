<?php

use Spatie\LaravelSettings\Migrations\SettingsMigration;

return new class extends SettingsMigration
{
    public function up(): void
    {
        // PLACEHOLDER until the owner gives the number: null uses the sales number (Settings › Sales).
        $this->migrator->add('bot.support_phone_e164', null);
        $this->migrator->add('bot.support_hours', null);
    }
};
