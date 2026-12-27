<?php

use App\Models\AuditLog;
use App\Models\Event;
use App\Models\EventSubmission;
use App\Models\Registration;
use App\Models\TeamMember;
use App\Models\User;
use App\Notifications\EventChanged;
use App\Notifications\EventSubmissionOvertaken;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('public');
    Notification::fake();
    $this->travelTo('2026-12-01 09:00:00');

    $this->organizer = User::factory()->organizer()->create(['name' => 'Himpunan Mahasiswa Informatika']);
    $this->member = User::factory()->student()->create(['name' => 'Rina Kartika']);
    TeamMember::factory()->accepted()->create(['organizer_id' => $this->organizer->id, 'member_id' => $this->member->id]);

    $this->event = Event::factory()->for($this->organizer, 'organizer')->create([
        'title' => 'Seminar Karier',
        'format' => 'offline',
        'location' => 'Auditorium Utama',
        'online_url' => null,
        'starts_at' => '2026-12-16 13:00:00',
        'ends_at' => '2026-12-16 16:00:00',
        'registration_closes_at' => '2026-12-15 23:59:00',
        'quota' => 40,
        'poster' => null,
    ]);
});

/**
 * Build the edit form of an event with some fields changed.
 *
 * @return array<string, mixed>
 */
function submissionForm(Event $event, array $overrides = []): array
{
    return [
        ...$event->only(['title', 'category', 'description', 'requirements', 'format', 'location', 'online_url', 'audience', 'contact_name', 'contact_phone']),
        // A form sends numbers as text.
        'quota' => (string) $event->quota,
        'review_period_days' => (string) $event->review_period_days,
        'starts_at' => $event->starts_at->format('Y-m-d\TH:i'),
        'ends_at' => $event->ends_at->format('Y-m-d\TH:i'),
        'registration_closes_at' => $event->registration_closes_at->format('Y-m-d\TH:i'),
        ...$overrides,
    ];
}

it('publishes a new event of an admin and submits that of an organizer', function (string $state, bool $published) {
    $user = User::factory()->{$state}()->create();

    $this->actingAs($user)->post(route('manage.events.store'), submissionForm($this->event, ['title' => 'Workshop Baru']))->assertSessionHasNoErrors();

    $event = Event::where('title', 'Workshop Baru')->sole();

    expect($event->approved_at !== null)->toBe($published)
        ->and($event->submissions()->where('type', 'create')->where('status', 'pending')->where('submitted_by', $user->id)->count())->toBe($published ? 0 : 1);
})->with([
    'admin' => ['admin', true],
    'organizer' => ['organizer', false],
]);

it('keeps the published event and saves only the changed fields as a submission', function () {
    Registration::factory()->for($this->event)->create();

    $this->actingAs($this->member)
        ->put(route('manage.events.update', $this->event), submissionForm($this->event, ['quota' => '60', 'starts_at' => '2026-12-16T14:00']))
        ->assertRedirect(route('manage.events.show', $this->event))
        ->assertSessionHas('success', 'Perubahan diajukan.');

    $submission = EventSubmission::sole();

    expect($this->event->fresh())
        ->quota->toBe(40)
        ->starts_at->format('H:i')->toBe('13:00')
        ->and($submission->type)->toBe('update')
        ->and($submission->status)->toBe('pending')
        ->and($submission->submitted_by)->toBe($this->member->id)
        ->and($submission->changes)->toEqual([
            'quota' => ['old' => 40, 'new' => 60],
            'starts_at' => ['old' => '2026-12-16 13:00:00', 'new' => '2026-12-16 14:00:00'],
        ])
        ->and(AuditLog::sole()->action)->toBe('event_submission.created');
    Notification::assertNothingSentTo(Registration::sole()->user);

    $this->actingAs($this->organizer)
        ->get(route('manage.events.show', $this->event))
        ->assertSee('Disetujui')
        ->assertSee('Perubahan menunggu persetujuan')
        ->assertSee('Pengajuan (1)');

    $this->actingAs(User::factory()->student()->create())
        ->get(route('events.show', $this->event))
        ->assertDontSee('menunggu persetujuan');
});

it('submits nothing when no field changed', function () {
    $this->actingAs($this->organizer)
        ->put(route('manage.events.update', $this->event), submissionForm($this->event))
        ->assertSessionHas('error', 'Tidak ada isian yang diubah.');

    expect(EventSubmission::count())->toBe(0);
});

it('does not treat the line breaks of a browser as a change', function (string $saved) {
    $this->event->update(['requirements' => $saved]);

    $this->actingAs($this->organizer)
        ->put(route('manage.events.update', $this->event), submissionForm($this->event, ['requirements' => "Membawa laptop.\r\nMembawa kartu mahasiswa.", 'quota' => '60']))
        ->assertSessionHas('success', 'Perubahan diajukan.');

    expect(array_keys(EventSubmission::sole()->changes))->toBe(['quota']);
})->with([
    'saved with \\n' => ["Membawa laptop.\nMembawa kartu mahasiswa."],
    'saved with \\r\\n' => ["Membawa laptop.\r\nMembawa kartu mahasiswa."],
]);

it('stores a proposed poster next to the published one until the submission ends', function () {
    $this->event->update(['poster' => 'posters/old.jpg']);
    Storage::disk('public')->put('posters/old.jpg', 'old');

    $this->actingAs($this->organizer)
        ->put(route('manage.events.update', $this->event), submissionForm($this->event, ['poster' => UploadedFile::fake()->image('new.png')]))
        ->assertSessionHasNoErrors();

    $submission = EventSubmission::sole();
    $poster = $submission->changes['poster'];

    expect($poster['old'])->toBe('posters/old.jpg')
        ->and($this->event->fresh()->poster)->toBe('posters/old.jpg');
    Storage::disk('public')->assertExists(['posters/old.jpg', $poster['new']]);

    $this->actingAs($this->organizer)->delete(route('manage.events.submissions.destroy', [$this->event, $submission]));

    Storage::disk('public')->assertExists('posters/old.jpg');
    Storage::disk('public')->assertMissing($poster['new']);
});

it('takes the changed fields out of older submissions and tells the rest of the team', function () {
    $older = EventSubmission::factory()->for($this->event)->create([
        'type' => 'update',
        'submitted_by' => $this->member->id,
        'changes' => ['quota' => ['old' => 40, 'new' => 60], 'location' => ['old' => 'Auditorium Utama', 'new' => 'Aula Gedung B']],
    ]);
    $emptied = EventSubmission::factory()->for($this->event)->create([
        'type' => 'update',
        'submitted_by' => $this->member->id,
        'changes' => ['quota' => ['old' => 40, 'new' => 70]],
    ]);

    $this->actingAs($this->organizer)
        ->put(route('manage.events.update', $this->event), submissionForm($this->event, ['quota' => '80']))
        ->assertSessionHas('success', 'Perubahan diajukan.');

    expect($older->fresh())
        ->status->toBe('pending')
        ->changes->toEqual(['location' => ['old' => 'Auditorium Utama', 'new' => 'Aula Gedung B']])
        ->and($emptied->fresh()->status)->toBe('superseded')
        ->and($emptied->fresh()->setRelation('event', $this->event)->explanation())->toBe('Semua isian diubah oleh pengajuan yang lebih baru.');

    Notification::assertSentToTimes($this->member, EventSubmissionOvertaken::class, 1);
    Notification::assertSentTo($this->member, EventSubmissionOvertaken::class, fn (EventSubmissionOvertaken $notification) => $notification->fields === ['Kuota'] && ! $notification->byAdmin);
    Notification::assertNotSentTo($this->organizer, EventSubmissionOvertaken::class);
});

it('takes fields an admin changed directly out of waiting submissions', function () {
    $submission = EventSubmission::factory()->for($this->event)->create(['type' => 'update', 'changes' => ['quota' => ['old' => 40, 'new' => 60]]]);
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)
        ->get(route('manage.events.edit', $this->event))
        ->assertSee('1 pengajuan perubahan sedang menunggu persetujuan. Isian yang Anda ubah akan dihapus dari pengajuan itu.');

    $this->actingAs($admin)
        ->put(route('manage.events.update', $this->event), submissionForm($this->event, ['quota' => '50']))
        ->assertSessionHas('success', 'Perubahan disimpan.');

    expect($this->event->fresh()->quota)->toBe(50)
        ->and($submission->fresh()->status)->toBe('superseded')
        ->and($submission->fresh()->explanation())->toBe('Semua isian diubah oleh admin.');
    Notification::assertSentTo([$this->organizer, $this->member], EventSubmissionOvertaken::class, fn (EventSubmissionOvertaken $notification) => $notification->byAdmin);
});

it('changes a waiting event directly and submits a rejected one again', function (string $status, string $message, int $submissions) {
    $event = Event::factory()->for($this->organizer, 'organizer')->upcoming()->unapproved($status, 'Ruangan sudah dipakai.')->create();

    $this->actingAs($this->organizer)
        ->put(route('manage.events.update', $event), submissionForm($event, ['title' => 'Judul Baru']))
        ->assertSessionHas('success', $message);

    expect($event->fresh())
        ->title->toBe('Judul Baru')
        ->approved_at->toBeNull()
        ->approval_status->toBe('pending')
        ->and($event->submissions()->count())->toBe($submissions);
    Notification::assertNotSentTo($this->member, EventChanged::class);
})->with([
    'pending' => ['pending', 'Perubahan disimpan.', 1],
    'rejected' => ['rejected', 'Kegiatan diajukan kembali.', 2],
    'withdrawn' => ['withdrawn', 'Kegiatan diajukan kembali.', 2],
]);

it('lets the team ask once for a cancellation or a deletion', function (string $type, string $message, string $label) {
    $url = route('manage.events.submissions.store', $this->event);

    $this->actingAs($this->member)->post($url, ['type' => $type])->assertRedirect(route('manage.events.show', $this->event))->assertSessionHas('success', $message);
    $this->actingAs($this->organizer)->post($url, ['type' => $type])->assertForbidden();
    $this->actingAs($this->organizer)->get(route('manage.events.show', $this->event))->assertSee($label);

    expect(EventSubmission::sole())->type->toBe($type)->status->toBe('pending')
        ->and($this->event->fresh()->cancelled_at)->toBeNull();
})->with([
    'cancel' => ['cancel', 'Pembatalan diajukan.', 'Pembatalan menunggu persetujuan'],
    'delete' => ['delete', 'Penghapusan diajukan.', 'Penghapusan menunggu persetujuan'],
]);

it('refuses requests from others, for started events and of other kinds', function () {
    $url = route('manage.events.submissions.store', $this->event);

    $this->actingAs(User::factory()->organizer()->create())->post($url, ['type' => 'cancel'])->assertForbidden();
    $this->actingAs(User::factory()->admin()->create())->post($url, ['type' => 'cancel'])->assertForbidden();
    $this->actingAs($this->organizer)->post($url, ['type' => 'create'])->assertSessionHasErrors('type');

    $this->travelTo('2026-12-16 13:00:00');
    $this->actingAs($this->organizer)->post($url, ['type' => 'cancel'])->assertForbidden();

    expect(EventSubmission::count())->toBe(0);
});

it('withdraws a waiting submission', function () {
    $submission = EventSubmission::factory()->for($this->event)->create(['type' => 'cancel']);
    $url = route('manage.events.submissions.destroy', [$this->event, $submission]);

    $this->actingAs(User::factory()->organizer()->create())->delete($url)->assertForbidden();
    $this->actingAs($this->member)->delete($url)->assertRedirect(route('manage.events.submissions', $this->event))->assertSessionHas('success', 'Pengajuan ditarik.');

    expect($submission->fresh())->status->toBe('withdrawn')->decided_at->not->toBeNull()
        ->and(AuditLog::sole()->action)->toBe('event_submission.withdrawn');

    $this->actingAs($this->member)->delete($url)->assertForbidden();
});

it('does not withdraw a submission through another event', function () {
    $submission = EventSubmission::factory()->for($this->event)->create(['type' => 'cancel']);
    $other = Event::factory()->for($this->organizer, 'organizer')->upcoming()->create();

    $this->actingAs($this->organizer)->delete(route('manage.events.submissions.destroy', [$other, $submission]))->assertNotFound();

    expect($submission->fresh()->status)->toBe('pending');
});

it('lists the submissions with their changes, status and note', function () {
    EventSubmission::factory()->for($this->event)->create([
        'type' => 'update',
        'submitted_by' => $this->member->id,
        'changes' => [
            'poster' => ['old' => null, 'new' => 'posters/new.jpg'],
            'quota' => ['old' => 40, 'new' => 60],
            'starts_at' => ['old' => '2026-12-16 13:00:00', 'new' => '2026-12-16 14:00:00'],
        ],
    ]);
    EventSubmission::factory()->for($this->event)->create(['type' => 'cancel', 'status' => 'rejected', 'admin_note' => 'Masih bisa dijalankan.', 'decided_at' => now()]);

    $response = $this->actingAs($this->organizer)->get(route('manage.events.submissions', $this->event))->assertOk();

    $response->assertSee('Riwayat pengajuan (2)')
        ->assertSeeInOrder(['Pembatalan', 'Ditolak', 'Catatan admin: Masih bisa dijalankan.', 'Perubahan', 'Mulai: 13.00 → 14.00 WIB', 'Kuota: 40 → 60', 'Poster: ditambahkan', 'Rina Kartika', 'Menunggu persetujuan', 'Tarik pengajuan'])
        ->assertSee('Perubahan tampil ke peserta setelah disetujui admin.');

    $this->actingAs(User::factory()->organizer()->create())->get(route('manage.events.submissions', $this->event))->assertForbidden();
});
