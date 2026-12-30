<?php

use Spatie\LaravelSettings\Migrations\SettingsMigration;

/** The message with the price, edited in Settings › Sales (ADR 0035). */
return new class extends SettingsMigration
{
    public function up(): void
    {
        $this->migrator->add('sales.offer_template_ar', __('quote.offer', [], 'ar'));
        $this->migrator->add('sales.offer_template_en', __('quote.offer', [], 'en'));
    }

    public function down(): void
    {
        $this->migrator->delete('sales.offer_template_ar');
        $this->migrator->delete('sales.offer_template_en');
    }
};
