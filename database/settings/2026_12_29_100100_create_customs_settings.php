<?php

use Spatie\LaravelSettings\Migrations\SettingsMigration;

/** A starting list, to be checked with the broker. What it cost before is for the owner to say. */
return new class extends SettingsMigration
{
    public function up(): void
    {
        $this->migrator->add('customs.papers', ['invoice', 'packing_list', 'origin', 'export_permit', 'quality', 'certificate', 'passport', 'driving_licence', 'vehicle_registration']);
        $this->migrator->add('customs.usual_usd', null);
        $this->migrator->add('customs.broker_id', null);
    }

    public function down(): void
    {
        foreach (['papers', 'usual_usd', 'broker_id'] as $name) {
            $this->migrator->deleteIfExists("customs.{$name}");
        }
    }
};
