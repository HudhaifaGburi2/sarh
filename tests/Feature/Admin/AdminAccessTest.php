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

it('creates staff accounts from the command line', function () {
    $this->artisan('sarh:staff', ['email' => 'sales@example.test', '--role' => 'sales', '--name' => 'Sales Desk'])
        ->expectsQuestion('Password (min. 12 characters)', 'a-long-password-123')
        ->assertSuccessful();

    expect(User::where('email', 'sales@example.test')->first()->hasRole('sales'))->toBeTrue();
});

it('writes labels and hints in a quiet colour that can be read', function () {
    // "oklch(lightness chroma hue)": dark enough for text on white, and a grey, not a colour.
    [$lightness, $chroma] = sscanf(filament()->getPanel('admin')->getColors()['gray'][500], 'oklch(%f %f');

    expect($lightness)->toBeLessThan(0.6)->and($chroma)->toBeLessThan(0.06);
});
