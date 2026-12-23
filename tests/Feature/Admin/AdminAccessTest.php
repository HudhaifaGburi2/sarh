<?php

use App\Models\User;

it('shows the staff login page', function () {
    $this->get('/admin/login')->assertOk();
});

it('lets every staff role into the panel', function (string $role) {
    expect(staff($role)->canAccessPanel(filament()->getPanel('admin')))->toBeTrue();
})->with(['owner', 'admin', 'sales', 'editor']);

it('keeps users without a staff role out of the panel', function () {
    $user = User::factory()->create();

    expect($user->canAccessPanel(filament()->getPanel('admin')))->toBeFalse();
    $this->actingAs($user)->get('/admin')->assertForbidden();
});

it('requires two-factor sign-in for owner and admin only', function (string $role, bool $required) {
    expect(staff($role)->mustUseTwoFactor())->toBe($required);
})->with([['owner', true], ['admin', true], ['sales', false], ['editor', false]]);

it('sends an owner without two-factor set up to the setup page', function () {
    $this->actingAs(staff('owner'))->get('/admin')->assertRedirectContains('multi-factor-authentication');
});

it('lets a sales user without two-factor reach the dashboard', function () {
    $this->actingAs(staff('sales'))->get('/admin')->assertOk();
});

it('keeps the greys of the panel grey', function () {
    // "oklch(0.49 0.05 231.6)": the second number is how colourful it is. Hints and labels use 400 to 600.
    foreach (filament()->getPanel('admin')->getColors()['gray'] as $shade) {
        sscanf($shade, 'oklch(%f %f %f)', $light, $chroma, $hue);
        expect($chroma)->toBeLessThan(0.06);
    }
});

it('creates staff accounts from the command line', function () {
    $this->artisan('sarh:staff', ['email' => 'sales@example.test', '--role' => 'sales', '--name' => 'Sales Desk'])
        ->expectsQuestion('Password (min. 12 characters)', 'a-long-password-123')
        ->assertSuccessful();

    expect(User::where('email', 'sales@example.test')->first()->hasRole('sales'))->toBeTrue();
});
