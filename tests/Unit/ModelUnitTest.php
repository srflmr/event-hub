<?php

use App\Models\Attendance;
use App\Models\AuditLog;
use App\Models\Event;
use App\Models\EventSubmission;
use App\Models\Faculty;
use App\Models\LateAttendanceSubmission;
use App\Models\Registration;
use App\Models\Review;
use App\Models\StudyProgram;
use App\Models\TeamMember;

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
    'late attendance submission' => [LateAttendanceSubmission::class, ['registration_id', 'proof_path', 'decision_note']],
    'review' => [Review::class, ['attendance_id', 'rating', 'comment', 'is_anonymous']],
    'attendance' => [Attendance::class, ['event_id', 'user_id', 'name', 'participant_type', 'institution']],
    'event submission' => [EventSubmission::class, ['event_id', 'type', 'changes', 'admin_note']],
    'team member' => [TeamMember::class, ['member_id']],
    'audit log' => [AuditLog::class, ['action', 'subject_type', 'subject_id', 'details', 'channel']],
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
    'registration reminded_24h_at' => [Registration::class, 'reminded_24h_at'],
    'registration reminded_1h_at' => [Registration::class, 'reminded_1h_at'],
    'attendance source' => [Attendance::class, 'source'],
    'attendance recorded_by' => [Attendance::class, 'recorded_by'],
    'attendance attended_at' => [Attendance::class, 'attended_at'],
    'late attendance submission status' => [LateAttendanceSubmission::class, 'status'],
    'late attendance submission decided_by' => [LateAttendanceSubmission::class, 'decided_by'],
    'late attendance submission decided_at' => [LateAttendanceSubmission::class, 'decided_at'],
    'event submission status' => [EventSubmission::class, 'status'],
    'event submission submitted_by' => [EventSubmission::class, 'submitted_by'],
    'event submission decided_by' => [EventSubmission::class, 'decided_by'],
    'event submission decided_at' => [EventSubmission::class, 'decided_at'],
    'team member organizer_id' => [TeamMember::class, 'organizer_id'],
    'team member accepted_at' => [TeamMember::class, 'accepted_at'],
    'audit log actor_id' => [AuditLog::class, 'actor_id'],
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
    'attendance' => [Attendance::class, ['attended_at' => 'datetime']],
    'registration' => [Registration::class, [
        'reminded_24h_at' => 'datetime',
        'reminded_1h_at' => 'datetime',
    ]],
    'late attendance submission' => [LateAttendanceSubmission::class, ['decided_at' => 'datetime']],
    'event submission' => [EventSubmission::class, ['changes' => 'array', 'decided_at' => 'datetime']],
    'team member' => [TeamMember::class, ['accepted_at' => 'datetime']],
    'audit log' => [AuditLog::class, ['details' => 'array']],
    'review' => [Review::class, ['rating' => 'integer', 'is_anonymous' => 'boolean']],
]);
