<?php

use Spatie\LaravelSettings\Migrations\SettingsMigration;

return new class extends SettingsMigration
{
    private const VALUES = [
        // PLACEHOLDER until the owner types the number: the group's link opens the driver app.
        'bot_phone_e164' => null,
        'announce' => true,
        'announce_after_hours' => 2,
        'announce_per_place' => 10,
        'announce_monthly_limit' => 300,
    ];

    public function up(): void
    {
        foreach (self::VALUES as $name => $value) {
            $this->migrator->add("bot.{$name}", $value);
        }
    }

    public function down(): void
    {
        foreach (array_keys(self::VALUES) as $name) {
            $this->migrator->deleteIfExists("bot.{$name}");
        }
    }
};
