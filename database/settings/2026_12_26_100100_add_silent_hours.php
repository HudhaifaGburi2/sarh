<?php

use Spatie\LaravelSettings\Migrations\SettingsMigration;

/** A proposed starting value; the owner changes it in the admin. */
return new class extends SettingsMigration
{
    public function up(): void
    {
        $this->migrator->add('logistics.silent_hours', 24);
    }

    public function down(): void
    {
        $this->migrator->deleteIfExists('logistics.silent_hours');
    }
};
