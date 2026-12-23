<?php

/*
 * What a form in the admin says when something is missing, in the language of the panel.
 * Screenshots for docs/screenshots/step-20 land in tests/Browser/Screenshots.
 */

use App\Filament\Pages\ManageLogisticsSettings;
use App\Filament\Resources\Loads\LoadResource;

it('says in the language of the panel what is missing', function (string $locale) {
    $staff = staff('admin');
    $staff->forceFill(['app_authentication_secret' => 'JBSWY3DPEHPK3PXP', 'name' => 'Sarh Admin'])->save();
    $this->actingAs($staff);

    visit(route('filament.admin.language', $locale))->assertScript('document.documentElement.lang', $locale);
    $page = visit(LoadResource::getUrl('create'))->resize(1440, 1000)->wait(1);
    // The browser's own hints would come first.
    $page->script('document.querySelectorAll("form").forEach((form) => { form.noValidate = true; })');
    $page->click('.fi-main button[type="submit"]')->wait(1.5)->assertVisible('[id="form.product_id-error"]')
        ->assertScript('document.getElementById("form.product_id-error").innerText.includes("مطلوب")', $locale === 'ar')
        ->assertScript('document.getElementById("form.product_id-error").innerText.includes("required")', $locale === 'en')
        ->assertNoJavaScriptErrors()->screenshot(true, "admin-form-errors-{$locale}-desktop")
        ->resize(390, 844)->wait(0.5)->screenshot(true, "admin-form-errors-{$locale}-mobile");
})->with(['ar', 'en']);

it('takes Arabic digits typed in a number field', function () {
    $staff = staff('admin');
    $staff->forceFill(['app_authentication_secret' => 'JBSWY3DPEHPK3PXP'])->save();
    $this->actingAs($staff);

    visit(ManageLogisticsSettings::getUrl())->resize(1440, 1000)->wait(1)
        ->clear('[id="form.offer_minutes"]')->typeSlowly('[id="form.offer_minutes"]', '٤٥')
        ->clear('[id="form.shortage_percent"]')->typeSlowly('[id="form.shortage_percent"]', '٠٫٧٥')
        ->assertValue('[id="form.offer_minutes"]', '45')->assertValue('[id="form.shortage_percent"]', '0.75')
        ->assertNoJavaScriptErrors();
});
