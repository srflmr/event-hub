<?php

use App\Models\Registration;
use App\Models\User;
use App\Policies\RegistrationPolicy;

it('lets only participants open Kegiatan saya', function (string $role, bool $allowed) {
    $user = (new User)->forceFill(['role' => $role]);

    expect((new RegistrationPolicy)->viewAny($user))->toBe($allowed);
})->with([
    'participant' => ['participant', true],
    'organizer' => ['organizer', false],
    'admin' => ['admin', false],
]);

it('lets only participants register', function (string $role, bool $allowed) {
    $user = (new User)->forceFill(['role' => $role]);

    expect((new RegistrationPolicy)->create($user))->toBe($allowed);
})->with([
    'participant' => ['participant', true],
    'organizer' => ['organizer', false],
    'admin' => ['admin', false],
]);

it('lets only the owner cancel a registration', function (string $role, int $userId, bool $allowed) {
    $user = (new User)->forceFill(['id' => $userId, 'role' => $role]);
    $registration = (new Registration)->forceFill(['user_id' => 1]);

    expect((new RegistrationPolicy)->delete($user, $registration))->toBe($allowed);
})->with([
    'owner' => ['participant', 1, true],
    'other participant' => ['participant', 2, false],
    'organizer' => ['organizer', 2, false],
    'admin' => ['admin', 2, false],
]);

it('lets only the owning participant record attendance', function (string $role, int $userId, bool $allowed) {
    $user = (new User)->forceFill(['id' => $userId, 'role' => $role]);
    $registration = (new Registration)->forceFill(['user_id' => 1]);

    expect((new RegistrationPolicy)->attend($user, $registration))->toBe($allowed);
})->with([
    'owner' => ['participant', 1, true],
    'other participant' => ['participant', 2, false],
    'organizer owner id' => ['organizer', 1, false],
    'organizer other id' => ['organizer', 2, false],
    'admin owner id' => ['admin', 1, false],
    'admin other id' => ['admin', 2, false],
]);
