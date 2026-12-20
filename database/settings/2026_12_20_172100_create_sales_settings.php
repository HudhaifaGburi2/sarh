<?php

use App\Quotes\Templates;
use Spatie\LaravelSettings\Migrations\SettingsMigration;

return new class extends SettingsMigration
{
    public function up(): void
    {
        // Start from the environment, so a server configured before this step keeps working.
        $this->migrator->add('sales.whatsapp_number_e164', config('sarh.whatsapp_e164') ?: null);
        $this->migrator->add('sales.sales_email', config('sarh.sales_email') ?: null);
        $this->migrator->add('sales.whatsapp_template_ar', Templates::QUOTE['ar']);
        $this->migrator->add('sales.whatsapp_template_en', Templates::QUOTE['en']);
        $this->migrator->add('sales.reply_template_ar', Templates::REPLY['ar']);
        $this->migrator->add('sales.reply_template_en', Templates::REPLY['en']);
    }
};
