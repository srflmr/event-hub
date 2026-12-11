<?php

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
