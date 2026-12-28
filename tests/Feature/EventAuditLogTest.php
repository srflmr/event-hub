<?php

use App\Models\Attendance;
use App\Models\AuditLog;
use App\Models\Event;
use App\Models\Registration;
use App\Models\Review;
use App\Models\User;
use App\Services\AuditLogService;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('public');
    Notification::fake();
    $this->organizer = User::factory()->organizer()->create();
});

/**
 * Build the submission of the event form from an event, saved or not.
 *
 * @return array<string, mixed>
 */
function auditEventForm(Event $event, array $overrides = []): array
{
    return [
        ...$event->only(['title', 'category', 'description', 'requirements', 'format', 'location', 'online_url', 'quota', 'audience', 'contact_name', 'contact_phone', 'review_period_days']),
        'starts_at' => $event->starts_at->format('Y-m-d\TH:i'),
        'ends_at' => $event->ends_at->format('Y-m-d\TH:i'),
        'registration_closes_at' => $event->registration_closes_at->format('Y-m-d\TH:i'),
        ...$overrides,
    ];
}

/**
 * Get the only log entry and check who did it to which data.
 */
function onlyAuditLog(User $actor, string $action, string $type, int $id): AuditLog
{
    $log = AuditLog::sole();

    expect($log->actor_id)->toBe($actor->id)
        ->and($log->action)->toBe($action)
        ->and($log->subject_type)->toBe($type)
        ->and($log->subject_id)->toBe($id)
        ->and($log->channel)->toBe('web');

    return $log;
}

it('records a new event', function () {
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)
        ->post(route('manage.events.store'), auditEventForm(Event::factory()->upcoming()->make(['title' => 'Seminar Karier'])))
        ->assertSessionHas('success');

    $log = onlyAuditLog($admin, 'event.created', 'event', Event::sole()->id);

    expect($log->details)->toBe(['title' => 'Seminar Karier']);
});

it('records the old and new values of an edited event', function () {
    $event = Event::factory()->for($this->organizer, 'organizer')->upcoming()->create(['quota' => 50]);
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)
        ->put(route('manage.events.update', $event), auditEventForm($event, ['quota' => '80']))
        ->assertSessionHas('success');

    $log = onlyAuditLog($admin, 'event.updated', 'event', $event->id);

    expect($log->details)->toEqual(['changes' => ['quota' => ['old' => 50, 'new' => 80]]]);
});

it('records nothing when the edit form is saved without changes', function () {
    $event = Event::factory()->for($this->organizer, 'organizer')->upcoming()->create();

    $this->actingAs(User::factory()->admin()->create())
        ->put(route('manage.events.update', $event), auditEventForm($event))
        ->assertSessionHas('success');

    expect(AuditLog::count())->toBe(0);
});

it('records a cancelled event', function () {
    $event = Event::factory()->for($this->organizer, 'organizer')->upcoming()->create();
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)->post(route('manage.events.cancel', $event));

    expect(onlyAuditLog($admin, 'event.cancelled', 'event', $event->id)->details)->toBe(['title' => $event->title]);
});

it('records a deleted event', function () {
    $event = Event::factory()->for($this->organizer, 'organizer')->upcoming()->create();
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)->delete(route('manage.events.destroy', $event));

    expect(onlyAuditLog($admin, 'event.deleted', 'event', $event->id)->details)
        ->toEqual(['title' => $event->title, 'organizer_id' => $this->organizer->id]);
});

it('records a new attendance code without the code', function (?string $oldCode, string $action) {
    $event = Event::factory()->for($this->organizer, 'organizer')->create(['starts_at' => now()->subHour(), 'ends_at' => now()->addHour(), 'attendance_code' => $oldCode]);

    $this->actingAs($this->organizer)->post(route('manage.events.attendance-code', $event))->assertSessionHas('success');

    expect(onlyAuditLog($this->organizer, $action, 'event', $event->id)->details)->toBeNull();
})->with([
    'first code' => [null, 'event.attendance_code_created'],
    'replaced code' => ['ABC234', 'event.attendance_code_replaced'],
]);

it('records a cancelled attendance', function () {
    $event = Event::factory()->for($this->organizer, 'organizer')->create(['starts_at' => now()->subHour(), 'ends_at' => now()->addHour()]);
    $registration = Registration::factory()->for($event)->create(['status' => 'registered']);
    $attendance = Attendance::factory()->create(['event_id' => $event->id, 'user_id' => $registration->user_id]);

    $this->actingAs($this->organizer)
        ->delete(route('manage.events.attendance.destroy', [$event, $attendance]))
        ->assertSessionHas('success');

    expect(onlyAuditLog($this->organizer, 'attendance.deleted', 'attendance', $attendance->id)->details)->toEqual([
        'event_id' => $event->id,
        'user_id' => $registration->user_id,
        'source' => $attendance->source,
        'attended_at' => $attendance->attended_at->toDateTimeString(),
    ]);
});

it('records a deleted review without its text or its author', function () {
    $event = Event::factory()->for($this->organizer, 'organizer')->past()->create();
    $review = Review::factory()->for(Attendance::factory()->create(['event_id' => $event->id]))->create();
    $admin = User::factory()->admin()->create();
    $this->travelTo($event->review_closes_at->copy()->addSecond());

    $this->actingAs($admin)
        ->delete(route('manage.events.reviews.destroy', [$event, $review]))
        ->assertSessionHas('success');

    expect(onlyAuditLog($admin, 'review.deleted', 'review', $review->id)->details)->toBe(['event_id' => $event->id]);
});

it('records nothing for a forbidden action', function () {
    $event = Event::factory()->upcoming()->create();

    $this->actingAs($this->organizer)->post(route('manage.events.cancel', $event))->assertForbidden();

    expect(AuditLog::count())->toBe(0);
});

it('undoes the action when it cannot be recorded', function () {
    $event = Event::factory()->for($this->organizer, 'organizer')->upcoming()->create();
    $this->mock(AuditLogService::class)->shouldReceive('record')->andThrow(new RuntimeException('Log failed.'));

    $this->actingAs(User::factory()->admin()->create())->post(route('manage.events.cancel', $event))->assertServerError();

    expect($event->fresh()->cancelled_at)->toBeNull();
    Notification::assertNothingSent();
});

it('keeps a saved event when telling the participants fails', function () {
    Storage::fake('public');
    Notification::shouldReceive('send')->andThrow(new RuntimeException('Queue failed.'));
    User::factory()->student()->create();

    $this->actingAs(User::factory()->admin()->create())
        ->post(route('manage.events.store'), auditEventForm(Event::factory()->upcoming()->make(['audience' => 'public'])))
        ->assertSessionHas('success');

    expect(Event::count())->toBe(1);
});
