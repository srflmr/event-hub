<?php

use App\Models\AuditLog;
use App\Models\Event;
use App\Models\User;
use App\Services\AuditLogService;
use Illuminate\Http\Request;

it('records who did what to which data', function () {
    $organizer = User::factory()->organizer()->create();
    $event = Event::factory()->for($organizer, 'organizer')->create();

    $log = app(AuditLogService::class)->record($organizer, 'event.cancelled', $event, ['title' => $event->title])->fresh();

    expect($log->actor->is($organizer))->toBeTrue()
        ->and($log->action)->toBe('event.cancelled')
        ->and($log->subject_type)->toBe('event')
        ->and($log->subject_id)->toBe($event->id)
        ->and($log->details)->toBe(['title' => $event->title])
        ->and($log->channel)->toBe('web')
        ->and($log->created_at)->not->toBeNull();
});

it('records the api channel for requests to the API', function () {
    $this->app->instance('request', Request::create('/api/v1/events'));
    $organizer = User::factory()->organizer()->create();

    expect(app(AuditLogService::class)->record($organizer, 'user.renamed', $organizer)->channel)->toBe('api');
});

it('records the changes of an update', function () {
    $event = Event::factory()->create(['title' => 'Seminar', 'quota' => 50]);
    $event->update(['title' => 'Seminar Karier', 'quota' => 80]);

    $log = app(AuditLogService::class)->recordChanges($event->organizer, 'event.updated', $event);

    // MySQL sorts the keys of a JSON object, so the order is not compared.
    expect($log->fresh()->details)->toEqual(['changes' => [
        'title' => ['old' => 'Seminar', 'new' => 'Seminar Karier'],
        'quota' => ['old' => 50, 'new' => 80],
    ]]);
});

it('records nothing when an update changes nothing', function () {
    $event = Event::factory()->create();
    $event->update(['title' => $event->title]);

    expect(app(AuditLogService::class)->recordChanges($event->organizer, 'event.updated', $event))->toBeNull()
        ->and(AuditLog::count())->toBe(0);
});

it('refuses to change or delete an entry', function (Closure $action) {
    $log = AuditLog::factory()->create(['action' => 'event.updated']);

    expect(fn () => $action($log))->toThrow(LogicException::class)
        ->and($log->fresh()->action)->toBe('event.updated');
})->with([
    'change' => [fn (AuditLog $log) => $log->update(['action' => 'event.deleted'])],
    'delete' => [fn (AuditLog $log) => $log->delete()],
]);
