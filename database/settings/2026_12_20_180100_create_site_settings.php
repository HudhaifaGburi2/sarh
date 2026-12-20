<?php

use Spatie\LaravelSettings\Migrations\SettingsMigration;

return new class extends SettingsMigration
{
    public function up(): void
    {
        // Start from config/sarh.php (and SARH_* in .env), so a configured server keeps its values.
        $this->migrator->add('site.phone_e164', config('sarh.phone_e164') ?: null);
        $this->migrator->add('site.office_address', (array) config('sarh.office.city'));
        $this->migrator->add('site.office_hours', (array) config('sarh.office.hours'));
        // PLACEHOLDER: central Baghdad until the owner gives the office's exact position.
        $this->migrator->add('site.office_latitude', 33.3152);
        $this->migrator->add('site.office_longitude', 44.3661);
        $this->migrator->add('site.map_url', null);
        $this->migrator->add('site.cr_number', config('sarh.cr_number') ?: null);
        $this->migrator->add('site.social', array_filter((array) config('sarh.social')));
        // Empty until the owner confirms figures and partners: both rows stay hidden.
        $this->migrator->add('site.stats', []);
        $this->migrator->add('site.partners', []);
    }
};
