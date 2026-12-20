<?php

use App\Models\User;

beforeEach(fn () => $this->refreshApplicationWithLocale('ar'));

it('sends guests to the staff login', function () {
    $this->get('/ar/_components')->assertRedirect(route('filament.admin.auth.login'));
});

it('forbids signed-in users without a staff role', function () {
    $this->actingAs(User::factory()->create())->get('/ar/_components')->assertForbidden();
});

it('shows the library to staff and keeps it out of search engines', function (string $role) {
    $this->actingAs(staff($role))
        ->get('/ar/_components')
        ->assertOk()
        ->assertHeader('X-Robots-Tag', 'noindex, nofollow')
        ->assertSee('<meta name="robots" content="noindex, nofollow">', false)
        ->assertSee('--navy-900')
        ->assertSee('i-whatsapp', false);
})->with(['owner', 'admin', 'sales', 'editor']);
