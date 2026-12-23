<?php

use Spatie\LaravelSettings\Migrations\SettingsMigration;

/** Starting values proposed in the plan; the owner changes them in the admin. */
return new class extends SettingsMigration
{
    public function up(): void
    {
        $this->migrator->add('logistics.show_full_hours', 48);
        $this->migrator->add('logistics.offer_minutes', 30);
        $this->migrator->add('logistics.late_cancel_hours', 24);
    }

    public function down(): void
    {
        foreach (['show_full_hours', 'offer_minutes', 'late_cancel_hours'] as $name) {
            $this->migrator->deleteIfExists("logistics.{$name}");
        }
    }
};
