<?php

use Spatie\LaravelSettings\Migrations\SettingsMigration;

/** The serials that offers and contracts written by hand have used until 19 December 2026. Later ones are typed in Settings › Sales. */
return new class extends SettingsMigration
{
    public function up(): void
    {
        $this->migrator->add('sales.serials_used', ['JOR' => 4, 'THA' => 2]);
    }

    public function down(): void
    {
        $this->migrator->delete('sales.serials_used');
    }
};
