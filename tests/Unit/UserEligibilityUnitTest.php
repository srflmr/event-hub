<?php

use App\Models\Event;
use App\Models\User;

/**
 * Build a verified, active participant without a database.
 *
 * An explicit date format keeps the datetime casts from asking a database connection for one.
 */
function eligibilityUser(array $attributes = []): User
{
    return (new User)->setDateFormat('Y-m-d H:i:s')->forceFill([
        'role' => 'participant',
        'participant_type' => 'student',
        'email_verified_at' => '2026-12-01 10:00:00',
        'deactivated_at' => null,
        ...$attributes,
    ]);
}

it('checks the participant type against the audience', function (string $audience, string $type, bool $eligible) {
    $event = new Event(['audience' => $audience]);

    expect(eligibilityUser(['participant_type' => $type])->isEligibleFor($event))->toBe($eligible);
})->with([
    'public event, student' => ['public', 'student', true],
    'public event, staff' => ['public', 'staff', true],
    'public event, public' => ['public', 'public', true],
    'campus event, student' => ['campus', 'student', true],
    'campus event, staff' => ['campus', 'staff', true],
    'campus event, public' => ['campus', 'public', false],
    'students event, student' => ['students', 'student', true],
    'students event, staff' => ['students', 'staff', false],
    'students event, public' => ['students', 'public', false],
]);

it('refuses accounts that cannot register for any event', function (array $attributes) {
    $event = new Event(['audience' => 'public']);

    expect(eligibilityUser($attributes)->isEligibleFor($event))->toBeFalse();
})->with([
    'organizer' => [['role' => 'organizer', 'participant_type' => null]],
    'admin' => [['role' => 'admin', 'participant_type' => null]],
    'unverified participant' => [['email_verified_at' => null]],
    'deactivated participant' => [['deactivated_at' => '2026-12-02 10:00:00']],
]);
