<?php

use App\Models\Attendance;
use App\Models\Event;
use App\Models\LateAttendanceSubmission;
use App\Models\Registration;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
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

it('sends proof once', function () {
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

    $this->actingAs($this->user)->get(route('events.late-attendance.show', $this->event))->assertSee('Menunggu keputusan')->assertDontSee('Bukti kehadiran');
    $this->actingAs($this->user)->get(route('events.show', $this->event))->assertSee('Lihat pengajuan')->assertDontSee('Ajukan kehadiran susulan');

    $this->actingAs($this->user)
        ->post(route('events.late-attendance.store', $this->event), ['proof' => UploadedFile::fake()->image('again.jpg')])
        ->assertSessionHas('error', 'Kehadiran susulan untuk kegiatan ini sudah diajukan.');
    expect(LateAttendanceSubmission::count())->toBe(1)
        ->and(Storage::disk('local')->allFiles())->toHaveCount(1);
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
