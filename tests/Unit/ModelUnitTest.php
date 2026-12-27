<?php

use App\Models\AttendanceRequest;
use App\Models\Event;
use App\Models\Faculty;
use App\Models\Registration;
use App\Models\Review;
use App\Models\StudyProgram;
use App\Models\WalkInAttendee;

it('allows mass assignment only for the allowlisted columns', function (string $model, array $fillable) {
    expect((new $model)->getFillable())->toBe($fillable);
})->with([
    'event' => [Event::class, [
        'title',
        'description',
        'category',
        'poster',
        'format',
        'location',
        'online_url',
        'starts_at',
        'ends_at',
        'registration_closes_at',
        'quota',
        'contact_name',
        'contact_phone',
        'requirements',
        'audience',
        'target_faculty_id',
        'target_study_program_id',
        'target_batch_year',
        'review_period_days',
    ]],
    'registration' => [Registration::class, ['event_id', 'user_id']],
    'attendance request' => [AttendanceRequest::class, ['registration_id', 'proof_path', 'review_note']],
    'review' => [Review::class, ['registration_id', 'rating', 'comment']],
    'walk-in attendee' => [WalkInAttendee::class, ['event_id', 'name']],
    'faculty' => [Faculty::class, ['name']],
    'study program' => [StudyProgram::class, ['faculty_id', 'name']],
]);

it('blocks mass assignment of system columns', function (string $model, string $column) {
    expect((new $model)->isFillable($column))->toBeFalse();
})->with([
    'event organizer_id' => [Event::class, 'organizer_id'],
    'event attendance_code' => [Event::class, 'attendance_code'],
    'event cancelled_at' => [Event::class, 'cancelled_at'],
    'event waitlist_status' => [Event::class, 'waitlist_status'],
    'event approved_at' => [Event::class, 'approved_at'],
    'event late_attendance_reminder_sent_at' => [Event::class, 'late_attendance_reminder_sent_at'],
    'registration status' => [Registration::class, 'status'],
    'registration attended_at' => [Registration::class, 'attended_at'],
    'registration reminded_24h_at' => [Registration::class, 'reminded_24h_at'],
    'registration reminded_1h_at' => [Registration::class, 'reminded_1h_at'],
    'attendance request status' => [AttendanceRequest::class, 'status'],
    'attendance request reviewed_at' => [AttendanceRequest::class, 'reviewed_at'],
]);

it('hides the event attendance code', function () {
    expect((new Event)->getHidden())->toContain('attendance_code');
});

it('casts its attributes', function (string $model, array $casts) {
    expect((new $model)->getCasts())->toMatchArray($casts);
})->with([
    'event' => [Event::class, [
        'starts_at' => 'datetime',
        'ends_at' => 'datetime',
        'registration_closes_at' => 'datetime',
        'cancelled_at' => 'datetime',
        'approved_at' => 'datetime',
        'late_attendance_reminder_sent_at' => 'datetime',
        'quota' => 'integer',
        'target_batch_year' => 'integer',
        'review_period_days' => 'integer',
    ]],
    'registration' => [Registration::class, [
        'attended_at' => 'datetime',
        'reminded_24h_at' => 'datetime',
        'reminded_1h_at' => 'datetime',
    ]],
    'attendance request' => [AttendanceRequest::class, ['reviewed_at' => 'datetime']],
    'review' => [Review::class, ['rating' => 'integer']],
]);
