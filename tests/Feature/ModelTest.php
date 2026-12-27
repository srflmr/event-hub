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
use App\Models\User;
use Illuminate\Database\Eloquent\MassAssignmentException;
use Illuminate\Database\UniqueConstraintViolationException;

it('links faculties and study programs', function () {
    $program = StudyProgram::factory()->create();
    $student = User::factory()->student()->create(['study_program_id' => $program->id]);

    expect($program->faculty)->toBeInstanceOf(Faculty::class)
        ->and($program->faculty->studyPrograms->first()->is($program))->toBeTrue()
        ->and($program->users->first()->is($student))->toBeTrue()
        ->and($student->studyProgram->is($program))->toBeTrue();
});

it('links organizers and their events', function () {
    $faculty = Faculty::factory()->create();
    $program = StudyProgram::factory()->create();
    $event = Event::factory()->create([
        'target_faculty_id' => $faculty->id,
        'target_study_program_id' => $program->id,
    ]);

    expect($event->organizer)->toBeInstanceOf(User::class)
        ->and($event->organizer->events->first()->is($event))->toBeTrue()
        ->and($event->targetFaculty->is($faculty))->toBeTrue()
        ->and($event->targetStudyProgram->is($program))->toBeTrue();
});

it('links registrations to events, users and late attendance submissions', function () {
    $registration = Registration::factory()->create();
    $decider = User::factory()->organizer()->create();
    $submission = LateAttendanceSubmission::factory()->for($registration)->create(['decided_by' => $decider->id]);

    expect($registration->event)->toBeInstanceOf(Event::class)
        ->and($registration->user)->toBeInstanceOf(User::class)
        ->and($registration->event->registrations->first()->is($registration))->toBeTrue()
        ->and($registration->user->registrations->first()->is($registration))->toBeTrue()
        ->and($registration->lateAttendanceSubmission->is($submission))->toBeTrue()
        ->and($submission->registration->is($registration))->toBeTrue()
        ->and($submission->decider->is($decider))->toBeTrue();
});

it('links attendances to events, attendees, recorders and reviews', function () {
    $recorder = User::factory()->organizer()->create();
    $attendance = Attendance::factory()->create(['recorded_by' => $recorder->id]);
    $review = Review::factory()->for($attendance)->create();

    expect($attendance->event)->toBeInstanceOf(Event::class)
        ->and($attendance->user)->toBeInstanceOf(User::class)
        ->and($attendance->event->attendances->first()->is($attendance))->toBeTrue()
        ->and($attendance->recorder->is($recorder))->toBeTrue()
        ->and($attendance->review->is($review))->toBeTrue()
        ->and($review->attendance->is($attendance))->toBeTrue()
        ->and($attendance->event->reviews->first()->is($review))->toBeTrue();
});

it('finds the attendance of a registration only for the same event and participant', function () {
    $registration = Registration::factory()->create();
    Attendance::factory()->create(['event_id' => $registration->event_id]);
    Attendance::factory()->create(['user_id' => $registration->user_id]);

    expect($registration->findAttendance())->toBeNull();

    $attendance = Attendance::factory()->create(['event_id' => $registration->event_id, 'user_id' => $registration->user_id]);

    expect($registration->findAttendance()->is($attendance))->toBeTrue();
});

it('separates registered attendees from walk-in attendees', function () {
    $event = Event::factory()->create();
    $registered = Registration::factory()->for($event)->attended()->create()->findAttendance();
    $withoutAccount = Attendance::factory()->walkIn()->for($event)->create();
    $withAccount = Attendance::factory()->for($event)->create();
    // A registration for another event does not count.
    Registration::factory()->for($withAccount->user)->create();

    expect(Attendance::registered()->pluck('id')->all())->toBe([$registered->id])
        ->and(Attendance::walkIn()->orderBy('id')->pluck('id')->all())->toBe([$withoutAccount->id, $withAccount->id]);
});

it('allows one attendance per account and event, and any number of people without an account', function () {
    $event = Event::factory()->create();
    Attendance::factory()->walkIn()->count(2)->for($event)->create();
    $attendance = Attendance::factory()->for($event)->create();

    expect($event->attendances()->count())->toBe(3)
        ->and(fn () => Attendance::factory()->for($event)->for($attendance->user)->create())
        ->toThrow(UniqueConstraintViolationException::class);
});

it('links event submissions to events, submitters and deciders', function () {
    $admin = User::factory()->admin()->create();
    $changes = ['title' => ['old' => 'Seminar', 'new' => 'Seminar Karier']];
    $submission = EventSubmission::factory()->create(['type' => 'update', 'changes' => $changes, 'decided_by' => $admin->id]);

    expect($submission->event)->toBeInstanceOf(Event::class)
        ->and($submission->event->submissions->first()->is($submission))->toBeTrue()
        ->and($submission->submitter)->toBeInstanceOf(User::class)
        ->and($submission->decider->is($admin))->toBeTrue()
        // MySQL sorts the keys of a JSON object, so the order is not compared.
        ->and($submission->fresh()->changes)->toEqual($changes);
});

it('links team members to organizers and participants, once per pair', function () {
    $member = TeamMember::factory()->accepted()->create();

    expect($member->organizer->teamMembers->first()->is($member))->toBeTrue()
        ->and($member->member->teamMemberships->first()->is($member))->toBeTrue()
        ->and(fn () => TeamMember::factory()->create(['organizer_id' => $member->organizer_id, 'member_id' => $member->member_id]))
        ->toThrow(UniqueConstraintViolationException::class);
});

it('keeps audit log entries when the actor is deleted', function () {
    $log = AuditLog::factory()->create(['details' => ['title' => 'Seminar Karier']]);

    expect($log->actor)->toBeInstanceOf(User::class)
        ->and($log->created_at)->not->toBeNull();

    $log->actor->delete();

    expect($log->fresh()->actor_id)->toBeNull()
        ->and($log->fresh()->details)->toBe(['title' => 'Seminar Karier']);
});

it('hides the attendance code', function () {
    $event = Event::factory()->create();
    $event->forceFill(['attendance_code' => 'ABC123'])->save();

    expect($event->fresh()->toArray())->not->toHaveKey('attendance_code');
});

it('rejects mass assignment of the user role', function () {
    expect(fn () => new User(['name' => 'Test', 'role' => 'admin']))
        ->toThrow(MassAssignmentException::class);
});
