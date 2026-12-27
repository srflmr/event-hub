<?php

use App\Models\Attendance;
use App\Models\Event;
use App\Models\EventSubmission;
use App\Models\Faculty;
use App\Models\Review;
use App\Models\TeamMember;
use App\Models\User;
use App\Services\AuditLogService;

/**
 * Get a model in the state it has right after a save that changed the given values.
 */
function savedModel(string $class, array $old, array $new)
{
    $model = (new $class)->setRawAttributes($old, sync: true);
    $model->setRawAttributes([...$old, ...$new]);
    $model->syncChanges();
    $model->syncOriginal();

    return $model;
}

it('uses a fixed name for each kind of data', function (string $class, string $name) {
    expect(AuditLogService::subjectType(new $class))->toBe($name);
})->with([
    'attendance' => [Attendance::class, 'attendance'],
    'event' => [Event::class, 'event'],
    'event submission' => [EventSubmission::class, 'event_submission'],
    'review' => [Review::class, 'review'],
    'team member' => [TeamMember::class, 'team_member'],
    'user' => [User::class, 'user'],
]);

it('refuses a kind of data without a name', function () {
    AuditLogService::subjectType(new Faculty);
})->throws(InvalidArgumentException::class);

it('lists the old and new value of each changed field', function () {
    $event = savedModel(Event::class, ['title' => 'Seminar', 'quota' => 50, 'location' => null], ['title' => 'Seminar Karier', 'quota' => '80', 'location' => 'Aula']);

    expect(AuditLogService::changesOf($event))->toBe([
        'title' => ['old' => 'Seminar', 'new' => 'Seminar Karier'],
        'quota' => ['old' => 50, 'new' => 80],
        'location' => ['old' => null, 'new' => 'Aula'],
    ]);
});

it('leaves out the timestamp and hidden attributes', function () {
    $user = savedModel(User::class, ['name' => 'HMIF', 'password' => 'old', 'remember_token' => 'a'], ['password' => 'new', 'remember_token' => 'b', 'updated_at' => '2026-12-02 08:00:00']);

    expect(AuditLogService::changesOf($user))->toBe([]);
});
