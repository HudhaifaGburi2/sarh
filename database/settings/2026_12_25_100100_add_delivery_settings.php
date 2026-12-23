<?php

use Spatie\LaravelSettings\Migrations\SettingsMigration;

/** A proposed starting value; the owner changes it in the admin. */
return new class extends SettingsMigration
{
    public function up(): void
    {
        $this->migrator->add('logistics.shortage_percent', 0.5);
    }

    public function down(): void
    {
        $this->migrator->deleteIfExists('logistics.shortage_percent');
    }
};
