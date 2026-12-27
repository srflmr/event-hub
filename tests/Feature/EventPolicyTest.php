<?php

use App\Models\Event;
use App\Models\Registration;
use App\Models\User;
use Illuminate\Support\Facades\Gate;

/**
 * Build the user for a policy actor; "owner" is the organizer who created the event.
 */
function policyActor(string $actor, User $owner): User
{
    return match ($actor) {
        'participant' => User::factory()->create(),
        'owner' => $owner,
        'other organizer' => User::factory()->organizer()->create(),
        'admin' => User::factory()->admin()->create(),
    };
}

/**
 * Create an event of the given status for the owner.
 */
function policyEvent(string $status, User $owner): Event
{
    $factory = Event::factory()->for($owner, 'organizer');

    return match ($status) {
        'upcoming' => $factory->upcoming()->create(),
        'ongoing' => $factory->create(['starts_at' => now()->subHour(), 'ends_at' => now()->addHour()]),
        'finished' => $factory->past()->create(),
        'cancelled' => $factory->upcoming()->cancelled()->create(),
    };
}

it('lets organizers and admins list events', function (string $actor, bool $allowed) {
    $owner = User::factory()->organizer()->create();

    expect(Gate::forUser(policyActor($actor, $owner))->allows('viewAny', Event::class))->toBe($allowed);
})->with([
    'participant' => ['participant', false],
    'organizer' => ['owner', true],
    'admin' => ['admin', true],
]);

it('lets organizers and admins create events', function (string $actor, bool $allowed) {
    $owner = User::factory()->organizer()->create();

    expect(Gate::forUser(policyActor($actor, $owner))->allows('create', Event::class))->toBe($allowed);
})->with([
    'participant' => ['participant', false],
    'organizer' => ['owner', true],
    'admin' => ['admin', true],
]);

it('checks each event ability by actor and status', function (string $ability, string $actor, string $status, bool $allowed) {
    $owner = User::factory()->organizer()->create();
    $event = policyEvent($status, $owner);

    expect(Gate::forUser(policyActor($actor, $owner))->allows($ability, $event))->toBe($allowed);
})->with(function () {
    // Which statuses allow each ability of an approved event for the owner and an admin.
    $rules = [
        'view' => ['upcoming', 'ongoing', 'finished', 'cancelled'],
        'update' => ['upcoming'],
        'cancel' => ['upcoming', 'ongoing'],
        'delete' => ['upcoming', 'ongoing', 'cancelled'],
        'manageWaitlist' => ['upcoming'],
        'manageAttendance' => ['upcoming', 'ongoing', 'finished', 'cancelled'],
        'viewReviews' => ['upcoming', 'ongoing', 'finished', 'cancelled'],
        'regenerateAttendanceCode' => ['upcoming', 'ongoing'],
        'cancelAttendance' => ['ongoing'],
        'requestCancellation' => ['upcoming'],
        'requestDeletion' => ['upcoming', 'cancelled'],
    ];

    // Abilities that only one of the two has. Organizers ask, admins do it themselves.
    $actors = [
        'cancel' => ['admin'],
        'delete' => ['admin'],
        'requestCancellation' => ['owner'],
        'requestDeletion' => ['owner'],
    ];

    $cases = [];

    foreach ($rules as $ability => $allowedStatuses) {
        foreach (['participant', 'owner', 'other organizer', 'admin'] as $actor) {
            foreach (['upcoming', 'ongoing', 'finished', 'cancelled'] as $status) {
                $allowed = in_array($actor, $actors[$ability] ?? ['owner', 'admin'], true) && in_array($status, $allowedStatuses, true);
                $cases["{$ability}, {$actor}, {$status}"] = [$ability, $actor, $status, $allowed];
            }
        }
    }

    return $cases;
});

it('blocks deleting an event with registrations', function (string $actor, string $ability, ?string $registrationStatus, bool $allowed) {
    $owner = User::factory()->organizer()->create();
    $event = policyEvent('upcoming', $owner);

    if ($registrationStatus !== null) {
        Registration::factory()->for($event)->create(['status' => $registrationStatus]);
    }

    expect(Gate::forUser(policyActor($actor, $owner))->allows($ability, $event))->toBe($allowed);
})->with([
    'owner, no registrations' => ['owner', 'requestDeletion', null, true],
    'admin, no registrations' => ['admin', 'delete', null, true],
    'owner, registered' => ['owner', 'requestDeletion', 'registered', false],
    'admin, registered' => ['admin', 'delete', 'registered', false],
    'owner, only waitlisted' => ['owner', 'requestDeletion', 'waitlisted', false],
    'admin, only waitlisted' => ['admin', 'delete', 'waitlisted', false],
]);

it('allows cancelling attendance until 24 hours after the event ends and blocks 1 minute later', function (string $now, ?string $cancelledAt, string $actor, bool $allowed) {
    $owner = User::factory()->organizer()->create();
    $event = Event::factory()->for($owner, 'organizer')->create([
        'starts_at' => '2026-12-16 13:00:00',
        'ends_at' => '2026-12-16 16:00:00',
        'cancelled_at' => $cancelledAt,
    ]);

    $this->travelTo($now);

    expect(Gate::forUser(policyActor($actor, $owner))->allows('cancelAttendance', $event))->toBe($allowed);
})->with([
    'owner at 24h boundary' => ['2026-12-17 16:00:00', null, 'owner', true],
    'admin at 24h boundary' => ['2026-12-17 16:00:00', null, 'admin', true],
    'other organizer at 24h boundary' => ['2026-12-17 16:00:00', null, 'other organizer', false],
    'participant at 24h boundary' => ['2026-12-17 16:00:00', null, 'participant', false],
    'owner 1 minute after 24h' => ['2026-12-17 16:01:00', null, 'owner', false],
    'admin 1 minute after 24h' => ['2026-12-17 16:01:00', null, 'admin', false],
    'owner when cancelled after start' => ['2026-12-16 14:00:00', '2026-12-16 13:30:00', 'owner', false],
]);
