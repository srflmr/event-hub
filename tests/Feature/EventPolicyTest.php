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
    // Which statuses allow each ability for the owner and an admin.
    $rules = [
        'view' => ['upcoming', 'ongoing', 'finished', 'cancelled'],
        'update' => ['upcoming', 'ongoing', 'finished'],
        'cancel' => ['upcoming', 'ongoing'],
        'delete' => ['upcoming', 'ongoing', 'cancelled'],
        'manageAttendance' => ['upcoming', 'ongoing', 'finished', 'cancelled'],
        'regenerateAttendanceCode' => ['upcoming', 'ongoing'],
    ];

    $cases = [];

    foreach ($rules as $ability => $allowedStatuses) {
        foreach (['participant', 'owner', 'other organizer', 'admin'] as $actor) {
            foreach (['upcoming', 'ongoing', 'finished', 'cancelled'] as $status) {
                $allowed = in_array($actor, ['owner', 'admin'], true) && in_array($status, $allowedStatuses, true);
                $cases["{$ability}, {$actor}, {$status}"] = [$ability, $actor, $status, $allowed];
            }
        }
    }

    return $cases;
});

it('blocks deleting an event with registrations', function (string $actor, ?string $registrationStatus, bool $allowed) {
    $owner = User::factory()->organizer()->create();
    $event = policyEvent('upcoming', $owner);

    if ($registrationStatus !== null) {
        Registration::factory()->for($event)->create(['status' => $registrationStatus]);
    }

    expect(Gate::forUser(policyActor($actor, $owner))->allows('delete', $event))->toBe($allowed);
})->with([
    'owner, no registrations' => ['owner', null, true],
    'admin, no registrations' => ['admin', null, true],
    'owner, registered' => ['owner', 'registered', false],
    'admin, registered' => ['admin', 'registered', false],
    'owner, only waitlisted' => ['owner', 'waitlisted', false],
    'admin, only waitlisted' => ['admin', 'waitlisted', false],
]);
