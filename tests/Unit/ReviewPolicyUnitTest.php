<?php

use App\Models\Attendance;
use App\Models\Event;
use App\Models\Review;
use App\Models\User;
use App\Policies\ReviewPolicy;

it('lets only the owning participant create a review', function (string $role, int $userId, bool $allowed) {
    $user = (new User)->forceFill(['id' => $userId, 'role' => $role]);
    $attendance = (new Attendance)->forceFill(['user_id' => 1]);

    expect((new ReviewPolicy)->create($user, $attendance))->toBe($allowed);
})->with([
    'owner' => ['participant', 1, true],
    'other participant' => ['participant', 2, false],
    'organizer owner id' => ['organizer', 1, false],
    'organizer other id' => ['organizer', 2, false],
    'admin owner id' => ['admin', 1, false],
    'admin other id' => ['admin', 2, false],
]);

it('lets only admins delete a review, after the review period', function (string $role, string $period, bool $allowed) {
    $user = (new User)->forceFill(['role' => $role]);

    $event = (new Event)->setDateFormat('Y-m-d H:i:s')->setRawAttributes(['ends_at' => now()->subDays(3)->format('Y-m-d H:i:s'), 'review_period_days' => $period === 'ended' ? 2 : 4]);

    expect((new ReviewPolicy)->delete($user, new Review, $event))->toBe($allowed);
})->with([
    'participant' => ['participant', 'ended', false],
    'organizer' => ['organizer', 'ended', false],
    'admin' => ['admin', 'ended', true],
    'admin during the period' => ['admin', 'open', false],
]);
