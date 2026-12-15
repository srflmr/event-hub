<?php

use App\Models\Registration;
use App\Models\User;
use App\Policies\ReviewPolicy;

it('lets only the owning participant create a review', function (string $role, int $userId, bool $allowed) {
    $user = (new User)->forceFill(['id' => $userId, 'role' => $role]);
    $registration = (new Registration)->forceFill(['user_id' => 1]);

    expect((new ReviewPolicy)->create($user, $registration))->toBe($allowed);
})->with([
    'owner' => ['participant', 1, true],
    'other participant' => ['participant', 2, false],
    'organizer owner id' => ['organizer', 1, false],
    'organizer other id' => ['organizer', 2, false],
    'admin owner id' => ['admin', 1, false],
    'admin other id' => ['admin', 2, false],
]);
