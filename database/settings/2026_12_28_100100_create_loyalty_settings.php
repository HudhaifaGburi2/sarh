<?php

use Spatie\LaravelSettings\Migrations\SettingsMigration;

/** Proposed starting values (the plan, section 9). The program stays closed until the owner opens it in the admin. */
return new class extends SettingsMigration
{
    public function up(): void
    {
        $level = fn (string $ar, string $en, int $trips, int $early, string $gainAr, string $gainEn): array => ['name_ar' => $ar, 'name_en' => $en, 'trips' => $trips, 'early_minutes' => $early, 'gain_ar' => $gainAr, 'gain_en' => $gainEn];

        $this->migrator->add('loyalty.is_open', false);
        $this->migrator->add('loyalty.name_ar', 'رفاق الأفق');
        $this->migrator->add('loyalty.name_en', 'Horizon Companions');
        $this->migrator->add('loyalty.point_usd', '0.25');
        $this->migrator->add('loyalty.early_access', true);
        $this->migrator->add('loyalty.late_limit', 3);
        $this->migrator->add('loyalty.late_days', 90);
        $this->migrator->add('loyalty.points', ['trip_home' => 10, 'trip_abroad' => 20, 'clean_trip' => 5, 'holiday_trip' => 15, 'invite' => 20]);
        $this->migrator->add('loyalty.levels', [
            $level('برونزي', 'Bronze', 0, 0, 'تجمع النقاط وتختار المكافآت', 'You collect points and choose rewards'),
            $level('فضي', 'Silver', 6, 10, '', ''),
            $level('ذهبي', 'Gold', 15, 30, 'أولوية في صرف الأجرة', 'Your pay is handled first'),
            $level('بلاتيني', 'Platinum', 30, 30, 'أولوية في صرف الأجرة، وهدية سنوية للعائلة، وشخص تتواصل معه في الشركة', 'Your pay is handled first, a yearly family gift, and a named contact in the company'),
        ]);
        $this->migrator->add('loyalty.holidays', []);
    }

    public function down(): void
    {
        foreach (['is_open', 'name_ar', 'name_en', 'point_usd', 'early_access', 'late_limit', 'late_days', 'points', 'levels', 'holidays'] as $name) {
            $this->migrator->deleteIfExists("loyalty.{$name}");
        }
    }
};
