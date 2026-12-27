<?php

/*
 * The request form of somebody who is signed in, and a page that was open while the site was updated.
 * Screenshots for docs/screenshots/step-38 land in tests/Browser/Screenshots.
 */

use App\Enums\OrganizationType;
use App\Models\Organization;
use App\Models\User;

const OPEN_FORM = '[...document.querySelectorAll("main a[href*=\"/quote\"], header a[href*=\"/quote\"]")].at(-1).click()';
const CODE = 'document.querySelector("#f-phoneCountry").innerText.trim()';

it('finds the details of the account in the form, with the flag, and lets them use others', function (string $locale, string $device, int $width, int $height) {
    $this->refreshApplicationWithLocale($locale);
    config(['sarh.features.client_portal' => true, 'services.google.client_id' => 'test-id', 'services.google.client_secret' => 'test-secret']);
    demoCatalogue();
    $company = Organization::factory()->create(['type' => OrganizationType::Merchant, 'name' => 'Test Trading Co.', 'country_iso3' => 'IRQ']);
    $user = User::factory()->create(['password' => null, 'phone_e164' => null, 'name' => 'Ali Test']);
    $user->identities()->create(['provider' => 'google', 'subject' => 'g-1']);
    $user->forceFill(['given_phone_e164' => '+9647700000001'])->save();
    $company->users()->attach($user);
    $this->actingAs($user);

    $page = visit("/{$locale}/account")->resize($width, $height)->wait(1);
    $page->script(OPEN_FORM);
    $page->wait(2)->assertPresent('#quote-sheet[open] #f-phoneCountry')
        ->assertScript(CODE, '+964')->assertScript('document.querySelector("#f-phoneCountry img").naturalWidth > 0', true)
        ->assertValue('#f-phone', '7700000001')->assertValue('#f-name', 'Ali Test')->assertValue('#f-company', 'Test Trading Co.')->assertValue('#f-country', 'IRQ')
        ->assertVisible('[data-quote-remembered]');
    $page->script('document.querySelector("#quote-contact-heading").scrollIntoView()');
    $page->wait(0.4)->assertScript('document.querySelector("#quote-sheet").scrollWidth <= innerWidth', true)
        ->screenshot(false, "known-{$locale}-{$device}")->assertNoAccessibilityIssues(2);

    $page->click('[data-quote-remembered] button')->wait(0.5)
        ->assertValue('#f-phone', '')->assertValue('#f-company', '')->assertMissing('[data-quote-remembered]:visible')->assertNoJavaScriptErrors();
})->with([
    ['ar', 'desktop', 1440, 900], ['en', 'desktop', 1440, 900], ['ar', 'mobile', 390, 844], ['en', 'mobile', 390, 844], ['ar', 'narrow', 320, 568], ['ar', 'tablet', 820, 1180],
]);

it('loads a page again that was open while the site was updated, and comes back to the form', function () {
    $this->refreshApplicationWithLocale('ar');
    $grade = demoCatalogue();

    $page = visit('/ar/products/bitumen/60-70')->resize(1440, 900)->wait(1);
    // As the page of an earlier version: it says another build, or nothing at all.
    $page->script('document.querySelector("meta[name=build]").remove(); window.__old = true');
    $page->click('[data-primary-quote]')->wait(3.5)
        ->assertScript('window.__old ?? null', null)
        ->assertPresent('#quote-sheet[open] [data-quote-product="'.$grade->id.'"]')
        ->assertScript('sessionStorage.getItem("sarh.quote.open")', null)
        ->assertNoJavaScriptErrors();

    // Once only: whatever stands in the page, it never goes round in circles.
    $page->script('document.querySelector("meta[name=build]").remove(); window.__old = true; document.querySelector("#quote-sheet").close()');
    $page->wait(0.5)->assertScript('window.__old', true);
});
