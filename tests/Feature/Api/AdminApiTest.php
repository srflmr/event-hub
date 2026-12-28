<?php

use App\Models\Attendance;
use App\Models\AuditLog;
use App\Models\Event;
use App\Models\EventSubmission;
use App\Models\Registration;
use App\Models\Review;
use App\Models\User;
use App\Notifications\EventSubmissionDecided;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;

beforeEach(function () {
    Notification::fake();
    $this->travelTo('2026-12-01 08:00:00');
    $this->admin = User::factory()->admin()->create();
    $this->event = Event::factory()->create([
        'title' => 'Seminar Karier',
        'starts_at' => '2026-12-16 13:00:00',
        'ends_at' => '2026-12-16 16:00:00',
        'registration_closes_at' => '2026-12-15 23:59:00',
        'category' => 'seminar',
        'quota' => 40,
        'review_period_days' => 7,
    ]);
});

/**
 * Send a request with a new token of an admin.
 *
 * @param  array<string, mixed>  $data
 */
function asAdmin(User $user, string $method, string $path, array $data = [], string $scope = 'admin'): TestResponse
{
    // Without this the test would keep the user of the request before.
    Auth::forgetGuards();

    return test()->withToken($user->createToken('Tes', [$scope], now()->addDay())->plainTextToken)->json($method, "/api/v1/admin{$path}", $data);
}

/**
 * Create a submission that waits for a decision on the event.
 *
 * @param  array<string, mixed>|null  $changes
 */
function submissionToDecide(Event $event, string $type, ?array $changes = null): EventSubmission
{
    if ($type === 'create') {
        $event->forceFill(['approved_at' => null])->save();
    }

    return EventSubmission::factory()->for($event)->for($event->organizer, 'submitter')->create(['type' => $type, 'changes' => $changes]);
}

it('is only for admins with a token of that scope', function (string $method, string $path) {
    $submission = submissionToDecide($this->event, 'cancel');
    $review = Review::factory()->for(Attendance::factory()->for($this->event)->create())->create();
    $path = str_replace(['{event}', '{submission}', '{review}'], [$this->event->id, $submission->id, $review->id], $path);

    $this->json($method, "/api/v1/admin{$path}")->assertUnauthorized();
    asAdmin($this->admin, $method, $path, scope: 'manager')->assertForbidden()->assertJsonPath('code', 'wrong_scope');

    foreach ([$this->event->organizer, User::factory()->student()->create()] as $user) {
        asAdmin($user, $method, $path)->assertForbidden()->assertJsonPath('code', 'forbidden');
    }

    expect($submission->fresh()->status)->toBe('pending')->and(Review::count())->toBe(1);
})->with([
    ['GET', '/events'], ['GET', '/events/{event}'], ['GET', '/events/{event}/reviews'], ['DELETE', '/events/{event}/reviews/{review}'],
    ['GET', '/event-submissions'], ['GET', '/event-submissions/{submission}'],
    ['POST', '/event-submissions/{submission}/approve'], ['POST', '/event-submissions/{submission}/reject'],
]);

it('lists and shows the events of every organizer with their recap', function () {
    $pending = Event::factory()->create(['title' => 'Kelas Git', 'category' => 'workshop', 'starts_at' => '2026-12-20 13:00:00', 'ends_at' => '2026-12-20 16:00:00']);
    submissionToDecide($pending, 'create');
    Registration::factory()->for($this->event)->create();

    asAdmin($this->admin, 'GET', '/events')->assertOk()
        ->assertJsonPath('data.*.id', [$this->event->id, $pending->id])
        ->assertJsonPath('data.0.recap.registered', 1)
        ->assertJsonPath('data.1.approval_status', 'pending');
    asAdmin($this->admin, 'GET', '/events?category=workshop')->assertJsonPath('data.*.id', [$pending->id]);
    asAdmin($this->admin, 'GET', "/events?organizer_id={$this->event->organizer_id}")->assertJsonPath('data.*.id', [$this->event->id]);
    asAdmin($this->admin, 'GET', '/events?status=pending&search=git')->assertJsonPath('data.*.id', [$pending->id]);
    asAdmin($this->admin, 'GET', "/events/{$pending->id}")->assertOk()->assertJsonPath('data.waiting_submissions.0.type', 'create');
    asAdmin($this->admin, 'GET', '/events/999999')->assertNotFound();
});

it('lists the submissions that wait, soonest event first', function () {
    $sooner = Event::factory()->create(['starts_at' => '2026-12-10 13:00:00', 'ends_at' => '2026-12-10 16:00:00']);
    $started = Event::factory()->create(['starts_at' => '2026-12-01 07:00:00', 'ends_at' => '2026-12-01 16:00:00']);
    $change = submissionToDecide($this->event, 'update', ['starts_at' => ['old' => '2026-12-16 13:00:00', 'new' => '2026-12-17 13:00:00'], 'poster' => ['old' => null, 'new' => 'posters/baru.jpg']]);
    $cancel = submissionToDecide($sooner, 'cancel');
    submissionToDecide($started, 'cancel');
    EventSubmission::factory()->for($this->event)->create(['status' => 'rejected']);

    asAdmin($this->admin, 'GET', '/event-submissions')->assertOk()
        ->assertJsonPath('data.*.id', [$cancel->id, $change->id])
        ->assertJsonPath('data.0.changes', null)
        ->assertJsonPath('data.1.event.title', 'Seminar Karier')
        ->assertJsonPath('data.1.submitted_by', $this->event->organizer->name)
        ->assertJsonPath('data.1.changes.starts_at', ['old' => '2026-12-16T13:00:00+07:00', 'new' => '2026-12-17T13:00:00+07:00'])
        ->assertJsonPath('data.1.changes.poster.new', Storage::disk('public')->url('posters/baru.jpg'));
    asAdmin($this->admin, 'GET', '/event-submissions?type=update')->assertJsonPath('data.*.id', [$change->id]);
    asAdmin($this->admin, 'GET', '/event-submissions?search=karier')->assertJsonPath('data.*.id', [$change->id]);
    asAdmin($this->admin, 'GET', "/event-submissions?organizer_id={$sooner->organizer_id}")->assertJsonPath('data.*.id', [$cancel->id]);
});

it('approves a submission as the admin saw it', function (string $type, ?array $changes, Closure $check) {
    $submission = submissionToDecide($this->event, $type, $changes);
    $version = asAdmin($this->admin, 'GET', "/event-submissions/{$submission->id}")->assertOk()
        ->assertJsonPath('data.event.quota', 40)
        ->json('data.version');

    asAdmin($this->admin, 'POST', "/event-submissions/{$submission->id}/approve", ['version' => $version])->assertOk()
        ->assertJsonPath('data.id', $submission->id)
        ->assertJsonPath('data.status', 'approved')
        ->assertJsonPath('data.event.title', 'Seminar Karier');

    $check->call($this);
    Notification::assertSentTo($this->event->organizer, EventSubmissionDecided::class);
    expect(AuditLog::where('action', 'event_submission.approved')->sole()->only(['actor_id', 'channel']))->toBe(['actor_id' => $this->admin->id, 'channel' => 'api']);
})->with([
    ['create', null, fn () => expect($this->event->fresh()->approved_at)->not->toBeNull()],
    ['update', ['quota' => ['old' => 40, 'new' => 60]], fn () => expect($this->event->fresh()->quota)->toBe(60)],
    ['cancel', null, fn () => expect($this->event->fresh()->cancelled_at)->not->toBeNull()],
    ['delete', null, fn () => expect($this->event->fresh())->toBeNull()],
]);

it('refuses an approval with a reason and changes nothing', function (Closure $change, string $code, string $message) {
    $submission = submissionToDecide($this->event, 'update', ['quota' => ['old' => 40, 'new' => 60]]);
    $version = $submission->fresh()->version();
    $change->call($this, $submission);

    asAdmin($this->admin, 'POST', "/event-submissions/{$submission->id}/approve", ['version' => $version])->assertConflict()
        ->assertExactJson(['message' => $message, 'code' => $code]);
    expect($this->event->fresh()->quota)->not->toBe(60);
})->with([
    'changed since' => [fn (EventSubmission $submission) => $submission->update(['changes' => ['quota' => ['old' => 40, 'new' => 80]]]), 'version_changed', 'Isi pengajuan baru saja berubah. Periksa kembali sebelum menyetujui.'],
    'withdrawn' => [fn (EventSubmission $submission) => $submission->forceFill(['status' => 'withdrawn'])->save(), 'not_waiting', 'Pengajuan ini sudah tidak menunggu persetujuan.'],
    'started' => [fn () => $this->travelTo('2026-12-16 14:00:00'), 'already_started', 'Kegiatan sudah dimulai, jadi pengajuan ini tidak diproses.'],
    'outdated' => [fn () => $this->event->update(['quota' => 50]), 'outdated', 'Isian ini sudah berubah sejak diajukan: Kuota.'],
]);

it('needs the version to approve and a note to reject', function () {
    $submission = submissionToDecide($this->event, 'cancel');

    asAdmin($this->admin, 'POST', "/event-submissions/{$submission->id}/approve")->assertUnprocessable()->assertJsonStructure(['errors' => ['version']]);
    asAdmin($this->admin, 'POST', "/event-submissions/{$submission->id}/reject")->assertUnprocessable()->assertJsonStructure(['errors' => ['admin_note']]);
    asAdmin($this->admin, 'POST', "/event-submissions/{$submission->id}/reject", ['admin_note' => 'Hubungi peserta dulu.'])->assertOk()
        ->assertJsonPath('data.status', 'rejected')
        ->assertJsonPath('data.admin_note', 'Hubungi peserta dulu.');
    asAdmin($this->admin, 'POST', "/event-submissions/{$submission->id}/reject", ['admin_note' => 'Lagi'])->assertConflict()->assertJsonPath('code', 'not_waiting');

    expect($this->event->fresh()->cancelled_at)->toBeNull();
});

it('deletes a review once the review period ended', function () {
    $review = Review::factory()->for(Attendance::factory()->for($this->event)->create())->create(['rating' => 1]);
    $elsewhere = Review::factory()->create();
    $path = "/events/{$this->event->id}/reviews";

    $this->travelTo('2026-12-23 23:59:59');
    asAdmin($this->admin, 'GET', $path)->assertOk()->assertJsonPath('data.*.id', [$review->id])->assertJsonPath('ratings.1', 1);
    asAdmin($this->admin, 'DELETE', "{$path}/{$review->id}")->assertConflict()->assertJsonPath('code', 'not_possible_now');

    $this->travelTo('2026-12-24 00:00:00');
    asAdmin($this->admin, 'DELETE', "{$path}/{$elsewhere->id}")->assertNotFound();
    asAdmin($this->admin, 'DELETE', "{$path}/{$review->id}")->assertNoContent();

    expect(Review::sole()->id)->toBe($elsewhere->id)
        ->and(AuditLog::where('action', 'review.deleted')->sole()->only(['channel', 'details']))->toBe(['channel' => 'api', 'details' => ['event_id' => $this->event->id]]);
});
