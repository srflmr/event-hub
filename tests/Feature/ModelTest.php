<?php

use App\Models\AttendanceRequest;
use App\Models\Event;
use App\Models\Faculty;
use App\Models\Registration;
use App\Models\Review;
use App\Models\StudyProgram;
use App\Models\User;
use App\Models\WalkInAttendee;
use Illuminate\Database\Eloquent\MassAssignmentException;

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

it('links registrations to events, users, reviews and attendance requests', function () {
    $registration = Registration::factory()->create();
    $review = Review::factory()->create(['registration_id' => $registration->id]);
    $request = AttendanceRequest::factory()->create(['registration_id' => $registration->id]);

    expect($registration->event)->toBeInstanceOf(Event::class)
        ->and($registration->user)->toBeInstanceOf(User::class)
        ->and($registration->event->registrations->first()->is($registration))->toBeTrue()
        ->and($registration->user->registrations->first()->is($registration))->toBeTrue()
        ->and($registration->review->is($review))->toBeTrue()
        ->and($registration->attendanceRequest->is($request))->toBeTrue()
        ->and($review->registration->is($registration))->toBeTrue()
        ->and($request->registration->is($registration))->toBeTrue();
});

it('links walk-in attendees to events', function () {
    $attendee = WalkInAttendee::factory()->create();

    expect($attendee->event)->toBeInstanceOf(Event::class)
        ->and($attendee->event->walkInAttendees->first()->is($attendee))->toBeTrue();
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
