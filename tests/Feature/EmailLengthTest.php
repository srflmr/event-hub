<?php

use App\Models\Event;
use App\Models\User;

it('checks the length of an email before its format', function (string $route, array $data, ?string $role, string $field) {
    $this->travelTo('2026-12-06 08:00:00');
    $organizer = User::factory()->organizer()->create();
    $event = Event::factory()->for($organizer, 'organizer')->create(['starts_at' => '2026-12-06 07:00:00', 'ends_at' => '2026-12-06 12:00:00']);

    match ($role) {
        'admin' => $this->actingAs(User::factory()->admin()->create()),
        'organizer' => $this->actingAs($organizer),
        null => null,
    };

    // Without a valid format, only the length rule can give this message.
    $this->withSession(['register_captcha_phrase' => 'abc12'])
        ->post(route($route, $route === 'manage.events.attendance.walk-in' ? $event : []), [...$data, 'email' => str_repeat('a', 256)])
        ->assertSessionHasErrors(['email' => "Kolom {$field} tidak boleh lebih dari 255 karakter."], errorBag: $route === 'admin.accounts.store' ? 'createAccount' : 'default');
})->with([
    'login' => ['login', ['password' => 'x'], null, 'email'],
    'forgotten password' => ['password.email', [], null, 'email'],
    'new password' => ['password.update', ['token' => 'x'], null, 'email'],
    'sign-up' => ['register', ['captcha' => 'abc12'], null, 'email'],
    'new account' => ['admin.accounts.store', [], 'admin', 'email'],
    'team invitation' => ['team.store', [], 'organizer', 'email peserta'],
    'person without a registration' => ['manage.events.attendance.walk-in', [], 'organizer', 'email'],
]);
