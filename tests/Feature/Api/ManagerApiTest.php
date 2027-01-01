<?php

use App\Models\Attendance;
use App\Models\AuditLog;
use App\Models\Event;
use App\Models\EventSubmission;
use App\Models\Registration;
use App\Models\Review;
use App\Models\StudyProgram;
use App\Models\TeamMember;
use App\Models\User;
use App\Notifications\EventSubmitted;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Notification;
use Illuminate\Testing\TestResponse;

beforeEach(function () {
    Notification::fake();
    $this->travelTo('2026-12-01 08:00:00');
    $this->organizer = User::factory()->organizer()->create(['name' => 'Himpunan']);
    $this->event = Event::factory()->for($this->organizer, 'organizer')->create([
        'title' => 'Seminar Karier',
        'starts_at' => '2026-12-16 13:00:00',
        'ends_at' => '2026-12-16 16:00:00',
        'registration_closes_at' => '2026-12-15 23:59:00',
        'quota' => 10,
        'audience' => 'public',
        'review_period_days' => 7,
    ]);
});

/**
 * Send a request with a new token of a manager.
 *
 * @param  array<string, mixed>  $data
 */
function asManager(User $user, string $method, string $path, array $data = [], string $scope = 'manager'): TestResponse
{
    // Without this the test would keep the user of the request before.
    Auth::forgetGuards();

    return test()->withToken($user->createToken('Tes', [$scope], now()->addDay())->plainTextToken)->json($method, "/api/v1/manage/events{$path}", $data);
}

/**
 * Get valid fields for an event, with the changes a test needs.
 *
 * @param  array<string, mixed>  $changes
 * @return array<string, mixed>
 */
function eventJson(array $changes = []): array
{
    return [
        'title' => 'Workshop Laravel',
        'category' => 'workshop',
        'description' => 'Belajar Laravel.',
        'requirements' => 'Membawa laptop',
        'starts_at' => '2027-01-15T13:00:00+07:00',
        'ends_at' => '2027-01-15T16:00:00+07:00',
        'registration_closes_at' => '2027-01-14T23:59:00+07:00',
        'format' => 'offline',
        'location' => 'Aula Utama',
        'quota' => 40,
        'audience' => 'campus',
        'contact_name' => 'Rani',
        'contact_phone' => '0813-2222-1111',
        'review_period_days' => 7,
        ...$changes,
    ];
}

/**
 * The endpoints of one event with valid data.
 *
 * @return list<array{string, string, array<string, mixed>}>
 */
function managerEndpoints(): array
{
    return [
        ['GET', '', []],
        ['PUT', '', eventJson()],
        ['POST', '/submissions', ['type' => 'cancel']],
        ['GET', '/registrations', []],
        ['POST', '/attendance-code', []],
        ['POST', '/attendance', ['name' => 'Hartono', 'participant_type' => 'public']],
        ['GET', '/reviews', []],
    ];
}

it('needs a token with the scope of a manager', function (string $method, string $path, array $data) {
    $this->json($method, "/api/v1/manage/events/{$this->event->id}{$path}", $data)->assertUnauthorized();

    foreach ([$this->event->id, 999999] as $id) {
        asManager($this->organizer, $method, "/{$id}{$path}", $data, scope: 'participant')->assertForbidden()->assertJsonPath('code', 'wrong_scope');
    }
})->with(managerEndpoints());

it('hides the events of other organizers', function (string $method, string $path, array $data) {
    $former = TeamMember::factory()->accepted()->create(['organizer_id' => $this->organizer->id]);
    $formerMember = $former->member;
    $former->delete();
    $invited = TeamMember::factory()->create(['organizer_id' => $this->organizer->id])->member;

    foreach ([User::factory()->organizer()->create(), $formerMember, $invited] as $user) {
        asManager($user, $method, "/{$this->event->id}{$path}", $data)->assertNotFound()->assertJsonPath('code', 'not_found');
    }

    expect($this->event->fresh()->only(['title', 'attendance_code']))->toBe(['title' => 'Seminar Karier', 'attendance_code' => $this->event->attendance_code])
        ->and(EventSubmission::count())->toBe(0)
        ->and(Attendance::count())->toBe(0);
})->with(managerEndpoints());

it('lists the events of the organizers the user manages', function () {
    $member = User::factory()->student()->create();
    $second = User::factory()->organizer()->create();
    TeamMember::factory()->accepted()->create(['organizer_id' => $this->organizer->id, 'member_id' => $member->id]);
    TeamMember::factory()->accepted()->create(['organizer_id' => $second->id, 'member_id' => $member->id]);
    $other = Event::factory()->for($second, 'organizer')->create(['starts_at' => '2026-12-20 13:00:00', 'ends_at' => '2026-12-20 16:00:00']);
    $other->forceFill(['approved_at' => null])->save();
    EventSubmission::factory()->for($other)->create(['status' => 'rejected', 'admin_note' => 'Lengkapi deskripsi.']);
    $hidden = Event::factory()->create();

    asManager($this->organizer, 'GET', '')->assertOk()->assertJsonPath('data.*.id', [$this->event->id]);
    asManager($member, 'GET', '')->assertOk()
        ->assertJsonPath('data.*.id', [$this->event->id, $other->id])
        ->assertJsonPath('data.0.approval_status', 'approved')
        ->assertJsonPath('data.1.approval_status', 'rejected')
        ->assertJsonPath('data.1.admin_note', 'Lengkapi deskripsi.')
        ->assertJsonMissingPath('data.0.attendance_code');
    asManager($member, 'GET', "?organizer_id={$second->id}")->assertJsonPath('data.*.id', [$other->id]);
    asManager($member, 'GET', '?status=rejected')->assertJsonPath('data.*.id', [$other->id]);
    asManager($member, 'GET', '?search=karier')->assertJsonPath('data.*.id', [$this->event->id]);
    asManager($member, 'GET', "?organizer_id={$hidden->organizer_id}")->assertUnprocessable();
    asManager($member, 'GET', '?per_page=51')->assertUnprocessable();
    asManager(User::factory()->student()->create(), 'GET', '')->assertForbidden();
});

it('shows an event with its code and recap', function () {
    $this->event->forceFill(['attendance_code' => 'K7Q2PX', 'online_url' => 'https://meet.example.com/abc'])->save();
    $registration = Registration::factory()->for($this->event)->create();
    Registration::factory()->for($this->event)->create(['status' => 'waitlisted']);
    $attendance = Attendance::factory()->for($this->event)->for($registration->user)->create();
    $walkIn = Attendance::factory()->for($this->event)->create();
    Review::factory()->for($attendance)->create(['rating' => 4]);
    Review::factory()->for($walkIn)->create(['rating' => 5]);
    $submission = EventSubmission::factory()->for($this->event)->create(['type' => 'cancel']);

    asManager($this->organizer, 'GET', "/{$this->event->id}")->assertOk()
        ->assertJsonPath('data.title', 'Seminar Karier')
        ->assertJsonPath('data.online_url', 'https://meet.example.com/abc')
        ->assertJsonPath('data.attendance_code', 'K7Q-2PX')
        ->assertJsonPath('data.waiting_submissions', [['id' => $submission->id, 'type' => 'cancel']])
        ->assertJsonPath('data.recap', ['registered' => 1, 'waitlisted' => 1, 'attended' => 1, 'walk_ins' => 1, 'reviews' => 2, 'average_rating' => 4.5, 'is_final' => false]);

    $this->travelTo('2026-12-24 00:00:00');
    asManager($this->organizer, 'GET', "/{$this->event->id}")->assertJsonPath('data.recap.is_final', true);
});

it('submits a new event to the admin', function () {
    $admin = User::factory()->admin()->create();

    $response = asManager($this->organizer, 'POST', '', eventJson(['waitlist' => true]))->assertCreated()
        ->assertJsonPath('data.title', 'Workshop Laravel')
        ->assertJsonPath('data.approval_status', 'pending')
        ->assertJsonPath('data.organizer.id', $this->organizer->id)
        ->assertJsonPath('data.starts_at', '2027-01-15T13:00:00+07:00')
        ->assertJsonPath('data.contact_phone', '+6281322221111')
        ->assertJsonPath('data.waitlist_status', 'open')
        ->assertJsonPath('data.waiting_submissions.0.type', 'create');

    $this->getJson('/api/v1/events/'.$response->json('data.id'))->assertNotFound();
    Notification::assertSentTo($admin, EventSubmitted::class);
    expect(AuditLog::where('action', 'event.created')->sole()->only(['actor_id', 'channel']))->toBe(['actor_id' => $this->organizer->id, 'channel' => 'api']);
});

it('reads times with any offset and without one as local time', function (string $startsAt) {
    asManager($this->organizer, 'POST', '', eventJson(['starts_at' => $startsAt]))->assertCreated()->assertJsonPath('data.starts_at', '2027-01-15T13:00:00+07:00');
})->with(['2027-01-15T06:00:00Z', '2027-01-15T14:00:00+08:00', '2027-01-15T13:00:59.123+07:00', '2027-01-15T13:00', '2027-01-15T13:00:00']);

it('refuses invalid events with the messages of the form', function (array $changes, string $field, string $message) {
    asManager($this->organizer, 'POST', '', eventJson($changes))->assertUnprocessable()->assertJsonPath("errors.{$field}.0", $message);
    expect(Event::count())->toBe(1);
})->with([
    [['starts_at' => 'besok'], 'starts_at', 'Kolom waktu mulai harus berupa waktu ISO 8601, misalnya 2027-01-15T13:00:00+07:00.'],
    [['starts_at' => '2027-02-30T13:00:00+07:00'], 'starts_at', 'Kolom waktu mulai harus berupa waktu ISO 8601, misalnya 2027-01-15T13:00:00+07:00.'],
    [['starts_at' => ['x']], 'starts_at', 'Kolom waktu mulai harus berupa waktu ISO 8601, misalnya 2027-01-15T13:00:00+07:00.'],
    [['starts_at' => '2026-12-01T07:00:00+07:00', 'registration_closes_at' => '2026-12-01T06:00:00+07:00'], 'starts_at', 'Waktu mulai harus setelah saat ini.'],
    [['location' => null], 'location', 'Lokasi wajib diisi untuk kegiatan Onsite dan Hybrid.'],
    [['review_period_days' => 1], 'review_period_days', 'Kolom masa ulasan harus bernilai 2 sampai 31.'],
]);

it('lets someone in several teams choose the organizer', function () {
    $member = User::factory()->student()->create();
    TeamMember::factory()->accepted()->create(['organizer_id' => $this->organizer->id, 'member_id' => $member->id]);
    asManager($member, 'POST', '', eventJson())->assertCreated()->assertJsonPath('data.organizer.id', $this->organizer->id);

    $second = TeamMember::factory()->accepted()->create(['member_id' => $member->id])->organizer;
    asManager($member, 'POST', '', eventJson())->assertUnprocessable()->assertJsonStructure(['errors' => ['organizer_id']]);
    asManager($member, 'POST', '', eventJson(['organizer_id' => User::factory()->organizer()->create()->id]))->assertUnprocessable();
    asManager($member, 'POST', '', eventJson(['organizer_id' => $second->id]))->assertCreated()->assertJsonPath('data.organizer.id', $second->id);
    asManager(User::factory()->student()->create(), 'POST', '', eventJson())->assertForbidden();
});

it('submits a change of a published event and leaves the event as it is', function () {
    asManager($this->organizer, 'PUT', "/{$this->event->id}", eventJson())->assertStatus(202)
        ->assertJsonPath('data.title', 'Seminar Karier')
        ->assertJsonPath('data.waiting_submissions.0.type', 'update');

    expect(EventSubmission::sole()->changes['title'])->toEqual(['old' => 'Seminar Karier', 'new' => 'Workshop Laravel'])
        ->and(EventSubmission::sole()->changes['starts_at']['new'])->toBe('2027-01-15 13:00:00');
});

it('accepts an event sent back as it was, also after the registration deadline', function () {
    $this->event->update(['format' => 'offline', 'location' => 'Aula', 'online_url' => null, 'contact_phone' => '+6281322221111', 'description' => 'Isi', 'requirements' => null]);
    $this->travelTo('2026-12-16 08:00:00');
    $data = asManager($this->organizer, 'GET', "/{$this->event->id}")->json('data');

    asManager($this->organizer, 'PUT', "/{$this->event->id}", $data)->assertOk()->assertJsonPath('data.waiting_submissions', []);
    expect(EventSubmission::count())->toBe(0);
});

it('changes an event that is not published directly, and submits a rejected one again', function (string $status, int $submissions) {
    $this->event->forceFill(['approved_at' => null])->save();
    EventSubmission::factory()->for($this->event)->create(['status' => $status, 'admin_note' => 'Catatan']);

    asManager($this->organizer, 'PUT', "/{$this->event->id}", eventJson(['requirements' => null]))->assertOk()
        ->assertJsonPath('data.title', 'Workshop Laravel')
        ->assertJsonPath('data.requirements', null)
        ->assertJsonPath('data.approval_status', 'pending');
    expect(EventSubmission::count())->toBe($submissions);
})->with([['pending', 1], ['rejected', 2]]);

it('clears an optional field that is left out', function () {
    $this->event->forceFill(['approved_at' => null, 'requirements' => 'Lama'])->save();

    asManager($this->organizer, 'PUT', "/{$this->event->id}", collect(eventJson())->except('requirements')->all())->assertOk()->assertJsonPath('data.requirements', null);
});

it('asks the admin to cancel or delete an event, once', function (string $type) {
    asManager($this->organizer, 'POST', "/{$this->event->id}/submissions", ['type' => $type])->assertStatus(202)->assertJsonPath('data.waiting_submissions.0.type', $type);
    asManager($this->organizer, 'POST', "/{$this->event->id}/submissions", ['type' => $type])->assertConflict()
        ->assertExactJson(['message' => 'Tindakan ini tidak bisa dilakukan pada keadaan kegiatan saat ini.', 'code' => 'not_possible_now']);
    asManager($this->organizer, 'POST', "/{$this->event->id}/submissions", ['type' => 'update'])->assertUnprocessable();

    expect($this->event->fresh()->cancelled_at)->toBeNull();
})->with(['cancel', 'delete']);

it('refuses actions that the event does not allow now', function (string $now, string $method, string $path, array $data) {
    $this->travelTo($now);

    asManager($this->organizer, $method, "/{$this->event->id}{$path}", $data)->assertConflict()->assertJsonPath('code', 'not_possible_now');
})->with([
    'change after the start' => ['2026-12-16 14:00:00', 'PUT', '', eventJson()],
    'cancellation after the start' => ['2026-12-16 14:00:00', 'POST', '/submissions', ['type' => 'cancel']],
    'code after the end' => ['2026-12-16 17:00:00', 'POST', '/attendance-code', []],
    'attendance too early' => ['2026-12-16 11:59:59', 'POST', '/attendance', ['name' => 'Hartono', 'participant_type' => 'public']],
    'attendance after the review period' => ['2026-12-24 00:00:00', 'POST', '/attendance', ['name' => 'Hartono', 'participant_type' => 'public']],
]);

it('lists the registrants with the data of the website', function () {
    $user = User::factory()->student()->create(['name' => 'Budi Santoso', 'email' => 'budi@example.com']);
    $registration = Registration::factory()->for($this->event)->for($user)->create();
    $other = User::factory()->student()->create(['name' => 'Citra Dewi', 'email' => 'citra@example.com']);
    $waiting = Registration::factory()->for($this->event)->for($other)->create(['status' => 'waitlisted']);
    Registration::factory()->create();

    $response = asManager($this->organizer, 'GET', "/{$this->event->id}/registrations")->assertOk()
        ->assertJsonPath('data.*.registration_id', [$registration->id, $waiting->id])
        ->assertJsonPath('data.1.waitlist_number', 1);

    expect($response->json('data.0'))->toBe([
        'registration_id' => $registration->id,
        'name' => 'Budi Santoso',
        'email' => 'budi@example.com',
        'participant_type' => 'student',
        'nim' => $user->nim,
        'status' => 'registered',
        'waitlist_number' => null,
        'registered_at' => $registration->created_at->toAtomString(),
    ]);
    asManager($this->organizer, 'GET', "/{$this->event->id}/registrations?search=BUDI")->assertJsonPath('data.*.registration_id', [$registration->id]);
});

it('creates and replaces the attendance code', function () {
    $first = asManager($this->organizer, 'POST', "/{$this->event->id}/attendance-code")->assertCreated()->json('data.attendance_code');
    $second = asManager($this->organizer, 'POST', "/{$this->event->id}/attendance-code")->assertCreated()->json('data.attendance_code');

    expect($first)->toMatch('/^[A-Z2-9]{3}-[A-Z2-9]{3}$/')
        ->and($second)->not->toBe($first)->toBe($this->event->fresh()->attendance_code_display)
        ->and(AuditLog::orderBy('id')->pluck('action')->all())->toBe(['event.attendance_code_created', 'event.attendance_code_replaced']);
});

it('records registered participants', function () {
    $registration = Registration::factory()->for($this->event)->create();
    $waiting = Registration::factory()->for($this->event)->create(['status' => 'waitlisted']);
    $elsewhere = Registration::factory()->create();
    $this->travelTo('2026-12-16 12:00:00');
    $path = fn (Registration $registration): string => "/{$this->event->id}/registrations/{$registration->id}/attendance";

    asManager($this->organizer, 'POST', $path($registration))->assertCreated()
        ->assertJsonPath('data.name', $registration->user->name)
        ->assertJsonPath('data.source', 'manual')
        ->assertJsonPath('data.attended_at', '2026-12-16T12:00:00+07:00');
    asManager($this->organizer, 'POST', $path($registration))->assertConflict()->assertJsonPath('code', 'already_attended');
    asManager($this->organizer, 'POST', $path($waiting))->assertConflict()->assertJsonPath('code', 'not_registered');
    asManager($this->organizer, 'POST', $path($elsewhere))->assertNotFound();
    expect(Attendance::sole()->recorded_by)->toBe($this->organizer->id);
});

it('adds people who came without registering', function () {
    $user = User::factory()->staff()->create(['email' => 'rina@example.com']);
    $this->travelTo('2026-12-16 13:30:00');
    $path = "/{$this->event->id}/attendance";

    asManager($this->organizer, 'POST', $path, ['name' => 'Hartono', 'participant_type' => 'public', 'institution' => 'PT Contoh'])->assertCreated()
        ->assertJsonPath('data.name', 'Hartono')->assertJsonPath('data.has_account', false)->assertJsonPath('data.institution', 'PT Contoh');
    asManager($this->organizer, 'POST', $path, ['email' => ' RINA@example.com'])->assertCreated()
        ->assertJsonPath('data.name', $user->name)->assertJsonPath('data.has_account', true)->assertJsonPath('data.participant_type', 'staff');
    asManager($this->organizer, 'POST', $path, ['email' => 'tidak-ada@example.com'])->assertUnprocessable()->assertJsonPath('code', 'no_account');
    asManager($this->organizer, 'POST', $path, [])->assertUnprocessable()->assertJsonStructure(['errors' => ['name', 'participant_type']]);
});

it('lists the reviews without the names of anonymous reviewers', function () {
    $named = Attendance::factory()->for($this->event)->create();
    $anonymous = Attendance::factory()->for($this->event)->create();
    Review::factory()->for($named)->create(['rating' => 5, 'is_anonymous' => false, 'created_at' => '2026-12-17 08:00:00']);
    Review::factory()->for($anonymous)->create(['rating' => 2, 'is_anonymous' => true, 'created_at' => '2026-12-17 09:00:00']);

    $response = asManager($this->organizer, 'GET', "/{$this->event->id}/reviews")->assertOk()
        ->assertJsonPath('data.*.rating', [2, 5])
        ->assertJsonPath('data.0.reviewer_name', null)
        ->assertJsonPath('data.1.reviewer_name', $named->user->name)
        ->assertJsonPath('ratings', ['5' => 1, '4' => 0, '3' => 0, '2' => 1, '1' => 0]);

    expect($response->content())->not->toContain($anonymous->user->name)->not->toContain('attendance_id');
});

it('shows the limits of the audience and leaves them to the website', function () {
    $program = StudyProgram::factory()->create(['name' => 'Informatika']);
    $this->event->update(['audience' => 'students', 'target_study_program_id' => $program->id, 'target_batch_year' => 2024]);
    $this->event->forceFill(['approved_at' => null])->save();

    asManager($this->organizer, 'GET', '')->assertJsonPath('data.0.audience_label', 'Mahasiswa Informatika angkatan 2024');

    asManager($this->organizer, 'PUT', "/{$this->event->id}", eventJson(['audience' => 'students', 'target_batch_year' => 2023]))
        ->assertOk()
        ->assertJsonPath('data.audience_label', 'Mahasiswa Informatika angkatan 2024');
    asManager($this->organizer, 'PUT', "/{$this->event->id}", eventJson(['audience' => 'campus']))
        ->assertOk()
        ->assertJsonPath('data.audience_label', 'Warga kampus');

    expect($this->event->fresh()->target_study_program_id)->toBeNull();
});
