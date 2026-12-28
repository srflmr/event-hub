<?php

use App\Models\Attendance;
use App\Models\AuditLog;
use App\Models\Event;
use App\Models\LateAttendanceSubmission;
use App\Models\Registration;
use App\Models\TeamMember;
use App\Models\User;
use App\Notifications\LateAttendanceDecided;
use App\Notifications\LateAttendanceSubmitted;
use App\Services\AttendanceService;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Notification::fake();
    Storage::fake('local');
    $this->travelTo('2026-12-16 18:00:00');
    $this->organizer = User::factory()->organizer()->create();
    $this->event = Event::factory()->for($this->organizer, 'organizer')->create([
        'title' => 'Seminar Karier',
        'starts_at' => '2026-12-16 13:00:00',
        'ends_at' => '2026-12-16 16:00:00',
        'registration_closes_at' => '2026-12-15 23:59:00',
    ]);
    $this->user = User::factory()->student()->create(['name' => 'Siti Rahma']);
    $this->registration = Registration::factory()->for($this->event)->for($this->user)->create();
});

/**
 * Add a submission of the registration, with a proof file on the private disk.
 */
function lateSubmission(Registration $registration, array $attributes = []): LateAttendanceSubmission
{
    $path = UploadedFile::fake()->image('proof.jpg')->store('attendance-proofs', 'local');

    return LateAttendanceSubmission::factory()->for($registration)->create(['proof_path' => $path, ...$attributes]);
}

it('sends proof once and tells the organizer and its team', function () {
    $member = TeamMember::factory()->for($this->organizer, 'organizer')->create(['accepted_at' => now()])->member;

    $this->actingAs($this->user)->get(route('events.show', $this->event))
        ->assertSee('Ajukan kehadiran susulan')
        ->assertSee('Kamis, 17 Desember 2026 23.59 WIB');
    $this->actingAs($this->user)->get(route('events.late-attendance.show', $this->event))->assertSee('Bukti kehadiran');

    $this->actingAs($this->user)
        ->post(route('events.late-attendance.store', $this->event), ['proof' => UploadedFile::fake()->image('foto saya.jpg')])
        ->assertRedirect(route('events.late-attendance.show', $this->event))
        ->assertSessionHas('success', 'Kehadiran susulan diajukan.');

    $submission = LateAttendanceSubmission::sole();
    expect($submission)->registration_id->toBe($this->registration->id)
        ->status->toBe('pending')
        ->proof_path->toStartWith('attendance-proofs/')
        ->proof_path->not->toContain('foto saya');
    Storage::disk('local')->assertExists($submission->proof_path);
    Notification::assertSentTo([$this->organizer, $member], LateAttendanceSubmitted::class);
    Notification::assertCount(2);

    $this->actingAs($this->user)->get(route('events.late-attendance.show', $this->event))->assertSee('Menunggu keputusan')->assertDontSee('Bukti kehadiran');
    $this->actingAs($this->user)->get(route('events.show', $this->event))->assertSee('Lihat pengajuan')->assertDontSee('Ajukan kehadiran susulan');

    $this->actingAs($this->user)
        ->post(route('events.late-attendance.store', $this->event), ['proof' => UploadedFile::fake()->image('again.jpg')])
        ->assertSessionHas('error', 'Kehadiran susulan untuk kegiatan ini sudah diajukan.');
    expect(LateAttendanceSubmission::count())->toBe(1)
        ->and(Storage::disk('local')->allFiles())->toHaveCount(1);
});

it('does not tell a team member about their own submission', function () {
    TeamMember::factory()->for($this->organizer, 'organizer')->for($this->user, 'member')->create(['accepted_at' => now()]);

    $this->actingAs($this->user)->post(route('events.late-attendance.store', $this->event), ['proof' => UploadedFile::fake()->image('a.png')]);

    Notification::assertSentTo($this->organizer, LateAttendanceSubmitted::class);
    Notification::assertNotSentTo($this->user, LateAttendanceSubmitted::class);
});

it('refuses a submission that is not allowed and keeps no file', function (string $case, string $message) {
    match ($case) {
        'not registered' => $this->registration->delete(),
        'waitlisted' => $this->registration->forceFill(['status' => 'waitlisted'])->save(),
        'attended' => Attendance::factory()->for($this->event)->for($this->user)->create(),
        'cancelled' => $this->event->forceFill(['cancelled_at' => now()])->save(),
        'ongoing' => $this->travelTo('2026-12-16 15:59:59'),
        'too late' => $this->travelTo('2026-12-18 00:00:00'),
    };

    $this->actingAs($this->user)->get(route('events.late-attendance.show', $this->event))
        ->assertRedirect(route('events.show', $this->event))
        ->assertSessionHas('error', $message);
    $this->actingAs($this->user)
        ->post(route('events.late-attendance.store', $this->event), ['proof' => UploadedFile::fake()->image('a.jpg')])
        ->assertRedirect(route('events.show', $this->event))
        ->assertSessionHas('error', $message);

    expect(LateAttendanceSubmission::count())->toBe(0)->and(Storage::disk('local')->allFiles())->toBe([]);
    Notification::assertNothingSent();
})->with([
    'not registered' => ['not registered', 'Anda belum terdaftar di kegiatan ini.'],
    'waitlisted' => ['waitlisted', 'Anda belum terdaftar di kegiatan ini.'],
    'attended' => ['attended', 'Kehadiran Anda sudah tercatat.'],
    'cancelled' => ['cancelled', 'Kehadiran susulan hanya bisa diajukan setelah kegiatan selesai.'],
    'ongoing' => ['ongoing', 'Kehadiran susulan hanya bisa diajukan setelah kegiatan selesai.'],
    'too late' => ['too late', 'Batas pengajuan kehadiran susulan sudah lewat.'],
]);

it('accepts a submission from the end of the event until the end of the next day', function (string $now) {
    $this->travelTo($now);

    $this->actingAs($this->user)
        ->post(route('events.late-attendance.store', $this->event), ['proof' => UploadedFile::fake()->image('a.webp')])
        ->assertSessionHas('success');
})->with(['2026-12-16 16:00:00', '2026-12-17 23:59:59']);

it('validates the proof', function (Closure $file) {
    $this->actingAs($this->user)
        ->post(route('events.late-attendance.store', $this->event), ['proof' => $file()])
        ->assertSessionHasErrors('proof');

    expect(Storage::disk('local')->allFiles())->toBe([]);
})->with([
    'missing' => [fn () => null],
    'pdf' => [fn () => UploadedFile::fake()->create('proof.pdf', 100, 'application/pdf')],
    'gif' => [fn () => UploadedFile::fake()->image('proof.gif')],
    'script named as image' => [function () {
        // A fake file takes its type from its name, so this needs a real file.
        $path = tempnam(sys_get_temp_dir(), 'proof');
        file_put_contents($path, '<?php echo 1;');

        return new UploadedFile($path, 'proof.jpg', 'image/jpeg', null, true);
    }],
    'too large' => [fn () => UploadedFile::fake()->image('proof.jpg')->size(2049)],
]);

it('keeps guests, organizers and admins out of the form', function () {
    $this->get(route('events.late-attendance.show', $this->event))->assertRedirect(route('login'));
    $this->post(route('events.late-attendance.store', $this->event))->assertRedirect(route('login'));

    foreach ([$this->organizer, User::factory()->admin()->create()] as $user) {
        $this->actingAs($user)->get(route('events.late-attendance.show', $this->event))->assertForbidden();
        $this->actingAs($user)->post(route('events.late-attendance.store', $this->event))->assertForbidden();
    }
});

it('limits submissions to 5 a minute', function () {
    for ($i = 0; $i < 5; $i++) {
        $this->actingAs($this->user)->post(route('events.late-attendance.store', $this->event))->assertSessionHasErrors('proof');
    }

    $this->actingAs($this->user)->post(route('events.late-attendance.store', $this->event))->assertTooManyRequests();
});

it('shows the managers every submission, the waiting ones first', function () {
    lateSubmission($this->registration);
    $rejected = Registration::factory()->for($this->event)->for(User::factory()->create(['name' => 'Bayu Saputra']))->create();
    lateSubmission($rejected, ['status' => 'rejected', 'decision_note' => 'Foto tidak menunjukkan <b>lokasi</b>.']);
    lateSubmission(Registration::factory()->for(User::factory()->create(['name' => 'Peserta Lain']))->create());

    $this->actingAs($this->organizer)->get(route('manage.events.late-attendance', $this->event))
        ->assertOk()
        ->assertSee('Kehadiran susulan (2)')
        ->assertSeeInOrder(['Siti Rahma', 'Menunggu keputusan', 'Setujui', 'Tolak', 'Bayu Saputra', 'Ditolak', 'Foto tidak menunjukkan <b>lokasi</b>.'])
        ->assertDontSee('Peserta Lain');
});

it('explains an empty list', function () {
    $this->actingAs($this->organizer)->get(route('manage.events.late-attendance', $this->event))
        ->assertSee('Belum ada pengajuan kehadiran susulan')
        ->assertSee('Kehadiran susulan (0)');
});

it('shows the proof only to the managers of the event', function () {
    $submission = lateSubmission($this->registration);
    $url = route('manage.events.late-attendance.proof', [$this->event, $submission]);

    $this->get($url)->assertRedirect(route('login'));

    foreach ([$this->user, User::factory()->organizer()->create()] as $user) {
        $this->actingAs($user)->get($url)->assertForbidden();
    }

    foreach ([$this->organizer, User::factory()->admin()->create()] as $user) {
        $this->actingAs($user)->get($url)
            ->assertOk()
            ->assertHeader('Content-Type', 'image/jpeg')
            ->assertHeader('X-Content-Type-Options', 'nosniff');
    }

    $own = Event::factory()->for($this->organizer, 'organizer')->create();
    $this->actingAs($this->organizer)->get(route('manage.events.late-attendance.proof', [$own, $submission]))->assertNotFound();

    Storage::disk('local')->delete($submission->proof_path);
    $this->actingAs($this->organizer)->get($url)->assertNotFound();
});

it('approves a submission, which records the attendance', function () {
    $submission = lateSubmission($this->registration);

    $this->actingAs($this->organizer)
        ->post(route('manage.events.late-attendance.approve', [$this->event, $submission]))
        ->assertRedirect(route('manage.events.late-attendance', $this->event))
        ->assertSessionHas('success', 'Kehadiran susulan Siti Rahma disetujui.');

    expect($submission->fresh())->status->toBe('approved')->decided_by->toBe($this->organizer->id)->decided_at->not->toBeNull()
        ->and($this->registration->findAttendance())->source->toBe('late_submission')->recorded_by->toBe($this->organizer->id)
        ->and(AuditLog::orderBy('id')->pluck('action')->all())->toBe(['attendance.created', 'late_attendance_submission.approved']);
    Notification::assertSentTo($this->user, LateAttendanceDecided::class, fn (LateAttendanceDecided $notification) => $notification->toArray($this->user)['message'] === 'Kehadiran susulan disetujui: Seminar Karier');

    $this->actingAs($this->organizer)->get(route('manage.events.attendance', $this->event))->assertSee('Susulan disetujui');
    $this->actingAs($this->user)->get(route('events.late-attendance.show', $this->event))->assertSee('Kehadiran Anda tercatat.');
});

it('rejects a submission with or without a note', function (?string $note) {
    $submission = lateSubmission($this->registration);

    $this->actingAs($this->organizer)
        ->post(route('manage.events.late-attendance.reject', [$this->event, $submission]), ['decision_note' => $note])
        ->assertSessionHas('success', 'Kehadiran susulan Siti Rahma ditolak.');

    expect($submission->fresh())->status->toBe('rejected')->decision_note->toBe($note)
        ->and($this->registration->findAttendance())->toBeNull();
    Notification::assertSentTo($this->user, function (LateAttendanceDecided $notification) use ($note) {
        $html = (string) $notification->toMail($this->user)->render();

        return $notification->toArray($this->user)['message'] === 'Kehadiran susulan ditolak: Seminar Karier'
            && str_contains($html, 'Catatan penyelenggara:') === ($note !== null)
            && ! str_contains($html, 'href="https://example.com"');
    });

    $page = $this->actingAs($this->user)->get(route('events.late-attendance.show', $this->event))->assertSee('Ditolak');
    $note === null ? $page->assertDontSee('Catatan penyelenggara') : $page->assertSee('Catatan penyelenggara: '.$note);
    $this->get(route('my-events.index', ['tab' => 'riwayat']))->assertSeeInOrder(['Seminar Karier', 'Ditolak', 'Lihat pengajuan']);
})->with([
    'note' => ['Foto [kabur](https://example.com).'],
    'no note' => [null],
]);

it('refuses to decide twice', function (string $route) {
    $submission = lateSubmission($this->registration, ['status' => 'rejected']);

    $this->actingAs($this->organizer)
        ->from(route('manage.events.late-attendance', $this->event))
        ->post(route($route, [$this->event, $submission]))
        ->assertSessionHas('error', 'Pengajuan ini sudah diputuskan.');

    expect($submission->fresh()->status)->toBe('rejected')->and(Attendance::count())->toBe(0);
})->with(['manage.events.late-attendance.approve', 'manage.events.late-attendance.reject']);

it('forbids deciding for others, for another event and after the review period', function () {
    $submission = lateSubmission($this->registration);
    $own = Event::factory()->for($this->organizer, 'organizer')->past()->create();

    foreach (['approve', 'reject'] as $action) {
        $url = route("manage.events.late-attendance.{$action}", [$this->event, $submission]);
        $this->actingAs($this->user)->post($url)->assertForbidden();
        $this->actingAs(User::factory()->organizer()->create())->post($url)->assertForbidden();
        $this->actingAs($this->organizer)->post(route("manage.events.late-attendance.{$action}", [$own, $submission]))->assertNotFound();
    }

    $this->travelTo($this->event->review_closes_at->copy()->addSecond());
    $this->actingAs($this->organizer)->post(route('manage.events.late-attendance.approve', [$this->event, $submission]))->assertForbidden();
    $this->actingAs($this->organizer)->get(route('manage.events.late-attendance', $this->event))->assertDontSee('Setujui');
    expect($submission->fresh()->status)->toBe('pending');
});

it('limits the length of the note', function () {
    $this->actingAs($this->organizer)
        ->post(route('manage.events.late-attendance.reject', [$this->event, lateSubmission($this->registration)]), ['decision_note' => str_repeat('a', 1001)])
        ->assertSessionHasErrors('decision_note');
});

it('approves a waiting submission when a manager records the participant', function () {
    $submission = lateSubmission($this->registration);

    app(AttendanceService::class)->recordRegistered($this->organizer, $this->event, $this->registration);

    expect($submission->fresh())->status->toBe('approved')->decided_by->toBe($this->organizer->id)
        ->and($this->registration->findAttendance()->source)->toBe('manual');
    Notification::assertSentTo($this->user, LateAttendanceDecided::class);
});

it('keeps a decided submission when attendance is recorded or cancelled later', function () {
    $submission = lateSubmission($this->registration, ['status' => 'rejected']);
    $service = app(AttendanceService::class);

    $attendance = $service->recordRegistered($this->organizer, $this->event, $this->registration);
    expect($submission->fresh()->status)->toBe('rejected');
    Notification::assertNothingSent();

    $submission->forceFill(['status' => 'approved'])->save();
    $service->cancel($this->organizer, $this->event, $attendance);
    expect($submission->fresh()->status)->toBe('approved');

    $this->actingAs($this->user)->get(route('events.late-attendance.show', $this->event))->assertSee('Kehadiran yang disetujui sudah dibatalkan penyelenggara.');
    $this->get(route('my-events.index', ['tab' => 'riwayat']))->assertSee('Belum tercatat');
});

it('closes submissions nobody decided on once the review period is over', function () {
    $scheduled = collect(app(Schedule::class)->events())->first(fn ($event) => str_contains($event->command, 'late-attendance:close-expired'));
    expect($scheduled?->expression)->toBe('* * * * *');

    $submission = lateSubmission($this->registration);
    $rejected = lateSubmission(Registration::factory()->for($this->event)->create(), ['status' => 'rejected']);

    $this->travelTo($this->event->review_closes_at);
    $this->artisan('late-attendance:close-expired')->expectsOutput('Closed late attendance submissions: 0')->assertSuccessful();
    $this->travelTo($this->event->review_closes_at->copy()->addSecond());
    $this->artisan('late-attendance:close-expired')->expectsOutput('Closed late attendance submissions: 1')->assertSuccessful();
    $this->artisan('late-attendance:close-expired')->expectsOutput('Closed late attendance submissions: 0')->assertSuccessful();

    expect($submission->fresh())->status->toBe('expired')->decided_by->toBeNull()
        ->and($rejected->fresh()->status)->toBe('rejected');
    Notification::assertCount(1);
    Notification::assertSentTo($this->user, LateAttendanceDecided::class, fn (LateAttendanceDecided $notification) => $notification->toArray($this->user)['message'] === 'Kehadiran susulan tidak diproses: Seminar Karier');

    $this->actingAs($this->user)->get(route('events.late-attendance.show', $this->event))->assertSee('Masa ulasan berakhir sebelum pengajuan ini diputuskan.');
});

it('describes the submission in the email to the organizer', function () {
    $user = User::factory()->make(['name' => '[Budi](https://example.com)']);
    $notification = new LateAttendanceSubmitted($this->event, $user);

    expect($notification->toMail($this->organizer)->subject)->toBe('Pengajuan kehadiran susulan: Seminar Karier')
        ->and($notification->toArray($this->organizer))->toBe(['event_id' => $this->event->id, 'message' => 'Pengajuan kehadiran susulan: Seminar Karier'])
        ->and((string) $notification->toMail($this->organizer)->render())->toContain('mengajukan kehadiran susulan')->not->toContain('href="https://example.com"');
});
