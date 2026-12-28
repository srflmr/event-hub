<?php

use App\Models\AuditLog;
use App\Models\Event;
use App\Models\EventSubmission;
use App\Models\Registration;
use App\Models\User;
use App\Notifications\EventChanged;
use App\Notifications\EventPublished;
use App\Notifications\EventSubmissionDecided;
use App\Notifications\EventSubmissionsClosed;
use App\Notifications\EventSubmitted;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('public');
    Notification::fake();
    $this->travelTo('2026-12-01 09:00:00');

    $this->admin = User::factory()->admin()->create();
    $this->organizer = User::factory()->organizer()->create(['name' => 'Himpunan Mahasiswa Informatika']);
    $this->event = Event::factory()->for($this->organizer, 'organizer')->create([
        'title' => 'Seminar Karier',
        'format' => 'offline',
        'location' => 'Auditorium Utama',
        'online_url' => null,
        'starts_at' => '2026-12-16 13:00:00',
        'ends_at' => '2026-12-16 16:00:00',
        'registration_closes_at' => '2026-12-15 23:59:00',
        'quota' => 40,
        'audience' => 'public',
        'poster' => null,
    ]);
});

/**
 * Create a waiting submission of the organizer for the event.
 *
 * @param  array<string, array{old: mixed, new: mixed}>|null  $changes
 */
function waitingSubmission(Event $event, string $type, ?array $changes = null): EventSubmission
{
    return EventSubmission::factory()->for($event)->create(['type' => $type, 'changes' => $changes, 'submitted_by' => $event->organizer_id])->refresh();
}

/**
 * Build the approve form for some submissions, as shown to the admin now.
 *
 * @return array{submissions: array<int, string>}
 */
function approveForm(EventSubmission ...$submissions): array
{
    return ['submissions' => collect($submissions)->mapWithKeys(fn (EventSubmission $submission) => [$submission->id => $submission->version()])->all()];
}

it('tells the admins about a submission', function () {
    $inactive = User::factory()->admin()->create(['deactivated_at' => now()]);

    $this->actingAs($this->organizer)->post(route('manage.events.submissions.store', $this->event), ['type' => 'cancel'])->assertSessionHas('success');

    Notification::assertSentTo($this->admin, EventSubmitted::class, fn (EventSubmitted $notification) => $notification->toArray($this->admin)['message'] === 'Pembatalan menunggu persetujuan: Seminar Karier');
    Notification::assertNotSentTo([$inactive, $this->organizer], EventSubmitted::class);
});

it('keeps the review pages and decisions to admins', function () {
    $submission = waitingSubmission($this->event, 'cancel');

    foreach ([$this->organizer, User::factory()->student()->create()] as $user) {
        $this->actingAs($user)->get(route('admin.event-submissions.index'))->assertForbidden();
        $this->actingAs($user)->get(route('admin.event-submissions.show', $this->event))->assertForbidden();
        $this->actingAs($user)->post(route('admin.event-submissions.approve', $this->event), approveForm($submission))->assertForbidden();
        $this->actingAs($user)->post(route('admin.event-submissions.reject', [$this->event, $submission]), ['admin_note' => 'Tidak.'])->assertForbidden();
    }

    expect($submission->fresh()->status)->toBe('pending');
});

it('lists one row per waiting event, soonest first, and counts them in the menu', function () {
    waitingSubmission($this->event, 'update', ['quota' => ['old' => 40, 'new' => 60]]);
    waitingSubmission($this->event, 'update', ['location' => ['old' => 'Auditorium Utama', 'new' => 'Aula Gedung B']]);
    $sooner = Event::factory()->create(['title' => 'Donor Darah', 'starts_at' => '2026-12-05 08:00:00', 'ends_at' => '2026-12-05 12:00:00']);
    waitingSubmission($sooner, 'cancel');
    $started = Event::factory()->create(['title' => 'Sudah Dimulai', 'starts_at' => '2026-12-01 08:00:00', 'ends_at' => '2026-12-01 12:00:00']);
    waitingSubmission($started, 'cancel');
    $decided = Event::factory()->upcoming()->create(['title' => 'Sudah Diputuskan']);
    waitingSubmission($decided, 'cancel')->forceFill(['status' => 'rejected'])->save();

    $this->actingAs($this->admin)
        ->get(route('admin.event-submissions.index'))
        ->assertOk()
        ->assertSeeInOrder(['Donor Darah', 'Pembatalan', 'Seminar Karier', 'Himpunan Mahasiswa Informatika', 'Perubahan (2)'])
        ->assertSee('Menampilkan 1–2 dari 2 kegiatan')
        ->assertSee('2<span class="visually-hidden"> kegiatan menunggu persetujuan</span>', false)
        ->assertDontSee('Sudah Dimulai')
        ->assertDontSee('Sudah Diputuskan');

    $this->actingAs($this->admin)
        ->get(route('admin.event-submissions.index', ['type' => 'update', 'organizer' => $this->organizer->id, 'search' => 'karier']))
        ->assertSee('Seminar Karier')
        ->assertDontSee('Donor Darah');
});

it('approves a new event and tells its organizer and the participants', function () {
    $participant = User::factory()->student()->create();
    $event = Event::factory()->for($this->organizer, 'organizer')->upcoming()->unapproved()->create(['title' => 'Workshop Baru', 'audience' => 'public']);
    $submission = $event->submissions()->sole();

    $this->actingAs($this->admin)
        ->get(route('admin.event-submissions.show', $event))
        ->assertOk()
        ->assertSee('Setujui kegiatan')
        ->assertSee('Detail kegiatan')
        ->assertSeeInOrder(['<dt>Kuota</dt>', '<dd>'.$event->quota.'</dd>'], false)
        ->assertDontSee('Lihat kegiatan');

    $this->actingAs($this->admin)
        ->post(route('admin.event-submissions.approve', $event), approveForm($submission))
        ->assertRedirect(route('admin.event-submissions.index'))
        ->assertSessionHas('success', 'Kegiatan disetujui.');

    expect($event->fresh()->approved_at)->not->toBeNull()
        ->and($submission->fresh())->status->toBe('approved')->decided_by->toBe($this->admin->id)
        ->and(AuditLog::sole()->action)->toBe('event_submission.approved');
    Notification::assertSentToTimes($participant, EventPublished::class, 1);
    Notification::assertSentTo($this->organizer, EventSubmissionDecided::class, fn (EventSubmissionDecided $notification) => $notification->approved && $notification->type === 'create');
});

it('applies one approved change and leaves the others waiting', function () {
    $participant = Registration::factory()->for($this->event)->create()->user;
    $quota = waitingSubmission($this->event, 'update', ['quota' => ['old' => 40, 'new' => 60]]);
    $location = waitingSubmission($this->event, 'update', ['location' => ['old' => 'Auditorium Utama', 'new' => 'Aula Gedung B']]);

    $this->actingAs($this->admin)
        ->get(route('admin.event-submissions.show', $this->event))
        ->assertSeeInOrder(['Perubahan yang diajukan (2)', 'Kuota', '40', '60', 'Lokasi', 'Auditorium Utama', 'Aula Gedung B', 'Setujui semua perubahan']);

    $this->actingAs($this->admin)
        ->post(route('admin.event-submissions.approve', $this->event), approveForm($quota))
        ->assertRedirect(route('admin.event-submissions.show', $this->event))
        ->assertSessionHas('success', 'Perubahan disetujui.');

    expect($this->event->fresh())->quota->toBe(60)->location->toBe('Auditorium Utama')
        ->and($quota->fresh()->status)->toBe('approved')
        ->and($location->fresh()->status)->toBe('pending');
    Notification::assertSentToTimes($participant, EventChanged::class, 1);

    $this->actingAs($this->admin)->get(route('admin.event-submissions.show', $this->event))->assertDontSee('Setujui semua perubahan');
});

it('approves all changes with one notification each', function () {
    $participant = Registration::factory()->for($this->event)->create()->user;
    $quota = waitingSubmission($this->event, 'update', ['quota' => ['old' => 40, 'new' => 60]]);
    $location = waitingSubmission($this->event, 'update', ['location' => ['old' => 'Auditorium Utama', 'new' => 'Aula Gedung B']]);

    $this->actingAs($this->admin)->post(route('admin.event-submissions.approve', $this->event), approveForm($quota, $location))->assertSessionHas('success');

    expect($this->event->fresh())->quota->toBe(60)->location->toBe('Aula Gedung B');
    Notification::assertSentToTimes($participant, EventChanged::class, 1);
    Notification::assertSentToTimes($this->organizer, EventSubmissionDecided::class, 1);
});

it('replaces the published poster when a new one is approved', function () {
    $this->event->update(['poster' => 'posters/old.jpg']);
    Storage::disk('public')->put('posters/old.jpg', 'old');
    Storage::disk('public')->put('posters/new.jpg', 'new');
    $submission = waitingSubmission($this->event, 'update', ['poster' => ['old' => 'posters/old.jpg', 'new' => 'posters/new.jpg']]);

    $this->actingAs($this->admin)->post(route('admin.event-submissions.approve', $this->event), approveForm($submission))->assertSessionHas('success');

    expect($this->event->fresh()->poster)->toBe('posters/new.jpg');
    Storage::disk('public')->assertExists('posters/new.jpg');
    Storage::disk('public')->assertMissing('posters/old.jpg');
});

it('explains why a change cannot be approved and applies nothing', function (Closure $changes, string $reason) {
    Registration::factory()->for($this->event)->count(2)->create();
    $valid = waitingSubmission($this->event, 'update', ['location' => ['old' => 'Auditorium Utama', 'new' => 'Aula Gedung B']]);
    $submission = waitingSubmission($this->event, 'update', $changes());

    $this->actingAs($this->admin)
        ->post(route('admin.event-submissions.approve', $this->event), approveForm($valid, $submission))
        ->assertRedirect(route('admin.event-submissions.show', $this->event))
        ->assertSessionHas('error', $reason);

    expect($this->event->fresh()->location)->toBe('Auditorium Utama')
        ->and($valid->fresh()->status)->toBe('pending')
        ->and($submission->fresh()->status)->toBe('pending')
        ->and(AuditLog::count())->toBe(0);
    Notification::assertNothingSent();
})->with([
    'quota below registrations' => [fn () => ['quota' => ['old' => 40, 'new' => 1]], 'Pengajuan ini belum bisa disetujui. Kuota tidak boleh kurang dari jumlah pendaftar (2).'],
    'narrower audience after registrations' => [fn () => ['audience' => ['old' => 'public', 'new' => 'students']], 'Pengajuan ini belum bisa disetujui. Terbuka untuk hanya bisa diperluas, karena sudah ada pendaftar atau antrean.'],
    'start already over' => [fn () => ['starts_at' => ['old' => '2026-12-16 13:00:00', 'new' => '2026-11-30 13:00:00'], 'registration_closes_at' => ['old' => '2026-12-15 23:59:00', 'new' => '2026-11-30 12:00:00']], 'Pengajuan ini belum bisa disetujui. Waktu mulai harus setelah saat ini. Batas pendaftaran harus setelah saat ini.'],
    'value changed since' => [fn () => ['quota' => ['old' => 30, 'new' => 60]], 'Isian ini sudah berubah sejak diajukan: Kuota.'],
]);

it('stops an approval when the content changed after the admin opened it', function () {
    $event = Event::factory()->for($this->organizer, 'organizer')->upcoming()->unapproved()->create();
    $form = approveForm($event->submissions()->sole());
    $event->update(['title' => 'Judul Lain']);

    $this->actingAs($this->admin)
        ->post(route('admin.event-submissions.approve', $event), $form)
        ->assertSessionHas('error', 'Isi pengajuan baru saja berubah. Periksa kembali sebelum menyetujui.');

    expect($event->fresh()->approved_at)->toBeNull();
});

it('stops an approval when a newer submission took over a part of the changes', function () {
    $submission = waitingSubmission($this->event, 'update', ['quota' => ['old' => 40, 'new' => 60], 'location' => ['old' => $this->event->location, 'new' => 'Aula Baru']]);
    $form = approveForm($submission);
    $submission->update(['changes' => ['quota' => ['old' => 40, 'new' => 60]]]);

    $this->actingAs($this->admin)
        ->post(route('admin.event-submissions.approve', $this->event), $form)
        ->assertSessionHas('error', 'Isi pengajuan baru saja berubah. Periksa kembali sebelum menyetujui.');

    expect($this->event->fresh()->quota)->toBe(40);
});

it('refuses to decide twice', function () {
    $submission = waitingSubmission($this->event, 'update', ['quota' => ['old' => 40, 'new' => 60]]);
    $form = approveForm($submission);
    $submission->forceFill(['status' => 'withdrawn'])->save();

    $this->actingAs($this->admin)->post(route('admin.event-submissions.approve', $this->event), $form)->assertSessionHas('error', 'Pengajuan ini sudah tidak menunggu persetujuan.');
    $this->actingAs($this->admin)->post(route('admin.event-submissions.reject', [$this->event, $submission]), ['admin_note' => 'Tidak.'])->assertSessionHas('error', 'Pengajuan ini sudah tidak menunggu persetujuan.');

    expect($this->event->fresh()->quota)->toBe(40);
});

it('shows the earlier message when nothing waits anymore', function () {
    $this->actingAs($this->admin)
        ->get(route('admin.event-submissions.show', $this->event))
        ->assertRedirect(route('admin.event-submissions.index'))
        ->assertSessionHas('error', 'Tidak ada pengajuan yang menunggu untuk kegiatan ini.');

    $this->actingAs($this->admin)
        ->withSession(['error' => 'Pengajuan ini sudah tidak menunggu persetujuan.'])
        ->get(route('admin.event-submissions.show', $this->event))
        ->assertSessionHas('error', 'Pengajuan ini sudah tidak menunggu persetujuan.');
});

it('cancels the event and closes the other submissions', function () {
    $participant = Registration::factory()->for($this->event)->create()->user;
    Storage::disk('public')->put('posters/new.jpg', 'new');
    $change = waitingSubmission($this->event, 'update', ['poster' => ['old' => null, 'new' => 'posters/new.jpg']]);
    $cancellation = waitingSubmission($this->event, 'cancel');

    $this->actingAs($this->admin)
        ->get(route('admin.event-submissions.show', $this->event))
        ->assertSee('Setujui pembatalan Seminar Karier?')
        ->assertSee('Pengajuan perubahan untuk kegiatan ini tidak diproses.');

    $this->actingAs($this->admin)
        ->post(route('admin.event-submissions.approve', $this->event), approveForm($cancellation))
        ->assertSessionHas('success', 'Pembatalan disetujui.');

    expect($this->event->fresh()->cancelled_at)->not->toBeNull()
        ->and($cancellation->fresh()->status)->toBe('approved')
        ->and($change->fresh()->status)->toBe('expired')
        ->and($change->fresh()->explanation())->toBe('Kegiatan dibatalkan.');
    Storage::disk('public')->assertMissing('posters/new.jpg');
    Notification::assertSentTo($participant, EventChanged::class, fn (EventChanged $notification) => $notification->cancelled);
    Notification::assertSentTo($this->organizer, EventSubmissionsClosed::class, fn (EventSubmissionsClosed $notification) => $notification->types === ['Perubahan'] && $notification->reason === 'cancelled');
});

it('deletes the event of an approved deletion, unless someone registered meanwhile', function () {
    $submission = waitingSubmission($this->event, 'delete');
    $registration = Registration::factory()->for($this->event)->create();

    $this->actingAs($this->admin)
        ->post(route('admin.event-submissions.approve', $this->event), approveForm($submission))
        ->assertSessionHas('error', 'Kegiatan ini sudah punya pendaftar atau antrean, jadi tidak bisa dihapus.');
    $this->assertModelExists($this->event);

    $registration->delete();
    $this->actingAs($this->admin)
        ->post(route('admin.event-submissions.approve', $this->event), approveForm($submission))
        ->assertRedirect(route('admin.event-submissions.index'))
        ->assertSessionHas('success', 'Penghapusan disetujui.');

    $this->assertModelMissing($this->event);
    Notification::assertSentTo($this->organizer, EventSubmissionDecided::class, fn (EventSubmissionDecided $notification) => $notification->toMail($this->organizer)->actionUrl === null);
});

it('closes waiting submissions when an admin cancels or deletes directly', function (string $action, string $reason) {
    $submission = waitingSubmission($this->event, 'update', ['quota' => ['old' => 40, 'new' => 60]]);

    $action === 'cancel'
        ? $this->actingAs($this->admin)->post(route('manage.events.cancel', $this->event))->assertSessionHas('success')
        : $this->actingAs($this->admin)->delete(route('manage.events.destroy', $this->event))->assertSessionHas('success');

    expect($submission->fresh()?->status)->toBe($action === 'cancel' ? 'expired' : null);
    Notification::assertSentTo($this->organizer, EventSubmissionsClosed::class, fn (EventSubmissionsClosed $notification) => $notification->reason === $reason);
})->with([
    'cancel' => ['cancel', 'cancelled'],
    'delete' => ['delete', 'deleted'],
]);

it('rejects a submission with a note', function () {
    Storage::disk('public')->put('posters/new.jpg', 'new');
    $submission = waitingSubmission($this->event, 'update', ['poster' => ['old' => null, 'new' => 'posters/new.jpg']]);
    $url = route('admin.event-submissions.reject', [$this->event, $submission]);

    $this->actingAs($this->admin)->post($url, ['admin_note' => ''])->assertSessionHasErrors('admin_note');
    $this->actingAs($this->admin)->post($url, ['admin_note' => 'Poster belum memuat **logo** kampus.'])->assertRedirect(route('admin.event-submissions.index'))->assertSessionHas('success', 'Pengajuan ditolak.');

    expect($submission->fresh())->status->toBe('rejected')->admin_note->toBe('Poster belum memuat **logo** kampus.')->decided_by->toBe($this->admin->id)
        ->and($this->event->fresh()->poster)->toBeNull()
        ->and(AuditLog::sole()->action)->toBe('event_submission.rejected');
    Storage::disk('public')->assertMissing('posters/new.jpg');
    Notification::assertSentTo($this->organizer, EventSubmissionDecided::class, fn (EventSubmissionDecided $notification) => ! $notification->approved && ! str_contains((string) $notification->toMail($this->organizer)->render(), '<strong>logo'));
});

it('drops a link left over when two changes are approved together', function () {
    $this->event->update(['format' => 'hybrid', 'online_url' => 'https://meet.example.com/a']);
    $format = waitingSubmission($this->event, 'update', ['format' => ['old' => 'hybrid', 'new' => 'offline']]);
    $link = waitingSubmission($this->event, 'update', ['online_url' => ['old' => 'https://meet.example.com/a', 'new' => 'https://meet.example.com/b']]);

    $this->actingAs($this->admin)->post(route('admin.event-submissions.approve', $this->event), approveForm($format, $link))->assertSessionHas('success');

    expect($this->event->fresh())->format->toBe('offline')->online_url->toBeNull();
});

it('closes the submissions of started events every minute and tells the organizer', function () {
    $scheduled = collect(app(Schedule::class)->events())->first(fn ($event) => str_contains($event->command, 'event-submissions:close-started'));
    expect($scheduled?->expression)->toBe('* * * * *');

    $change = waitingSubmission($this->event, 'update', ['quota' => ['old' => 40, 'new' => 60]]);
    $new = Event::factory()->for($this->organizer, 'organizer')->unapproved()->create(['starts_at' => '2026-12-16 13:00:00', 'ends_at' => '2026-12-16 15:00:00']);
    $later = Event::factory()->for($this->organizer, 'organizer')->create(['starts_at' => '2026-12-16 13:01:00', 'ends_at' => '2026-12-16 15:00:00']);
    $waiting = waitingSubmission($later, 'cancel');

    $this->travelTo('2026-12-16 13:00:00');
    $this->artisan('event-submissions:close-started')->assertSuccessful();

    expect($change->fresh()->status)->toBe('expired')
        ->and($change->fresh()->explanation())->toBe('Kegiatan sudah dimulai.')
        ->and($new->submissions()->sole()->explanation())->toBe('Waktu mulai kegiatan sudah lewat.')
        ->and($waiting->fresh()->status)->toBe('pending');
    Notification::assertSentToTimes($this->organizer, EventSubmissionsClosed::class, 2);

    $this->artisan('event-submissions:close-started')->assertSuccessful();
    Notification::assertSentToTimes($this->organizer, EventSubmissionsClosed::class, 2);
});

it('lets the organizer give an expired event a new time and submit it again', function () {
    $event = Event::factory()->for($this->organizer, 'organizer')->unapproved('expired')->create(['starts_at' => now()->subHour(), 'ends_at' => now()->addHour(), 'registration_closes_at' => now()->subDay()]);

    $this->actingAs($this->organizer)
        ->put(route('manage.events.update', $event), [
            ...$event->only(['title', 'category', 'description', 'requirements', 'format', 'location', 'online_url', 'quota', 'audience', 'contact_name', 'contact_phone', 'review_period_days']),
            'starts_at' => '2026-12-20T09:00',
            'ends_at' => '2026-12-20T11:00',
            'registration_closes_at' => '2026-12-19T09:00',
        ])
        ->assertSessionHas('success', 'Kegiatan diajukan kembali.');

    expect($event->fresh()->approval_status)->toBe('pending');
});
