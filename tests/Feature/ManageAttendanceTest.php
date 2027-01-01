<?php

use App\Models\Attendance;
use App\Models\Event;
use App\Models\Registration;
use App\Models\User;
use App\Services\AttendanceService;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Illuminate\Testing\TestResponse;

beforeEach(function () {
    Notification::fake();
    $this->travelTo(Carbon::parse('2026-12-06 10:00:00'));
    $this->organizer = User::factory()->organizer()->create();
    $this->event = Event::factory()->for($this->organizer, 'organizer')->create([
        'title' => 'Seminar Karier',
        'starts_at' => '2026-12-16 13:00:00',
        'ends_at' => '2026-12-16 16:00:00',
        'registration_closes_at' => '2026-12-15 23:59:00',
    ]);
});

/**
 * Create an event of the given status for the organizer.
 */
function attendanceEvent(User $organizer, string $status, array $attributes = []): Event
{
    $factory = Event::factory()->for($organizer, 'organizer');

    return match ($status) {
        'upcoming' => $factory->upcoming()->create($attributes),
        'ongoing' => $factory->create(['starts_at' => now()->subHour(), 'ends_at' => now()->addHour(), ...$attributes]),
        'finished' => $factory->past()->create($attributes),
        'cancelled' => $factory->upcoming()->cancelled()->create($attributes),
    };
}

/**
 * Create a registration for the event with the given participant attributes.
 */
function attendanceRecord(Event $event, string $name, array $attributes = [], string $type = 'student'): Registration
{
    // attended_at is not a column of the registration, so it becomes an attendance.
    return Registration::factory()
        ->for($event)
        ->for(User::factory()->{$type}()->create(['name' => $name]))
        ->when(isset($attributes['attended_at']), fn ($factory) => $factory->attended($attributes['attended_at']))
        ->create(Arr::except($attributes, 'attended_at'));
}

/**
 * Read the cells of every table row as text.
 *
 * @return list<list<string>>
 */
function attendeeRows(TestResponse $response): array
{
    preg_match('/<tbody>(.*?)<\/tbody>/s', $response->getContent(), $body);
    preg_match_all('/<tr>(.*?)<\/tr>/s', $body[1] ?? '', $rows);

    return array_map(function (string $row) {
        preg_match_all('/<td[^>]*>(.*?)<\/td>/s', $row, $cells);

        return array_map(fn (string $cell) => trim(preg_replace('/\s+/', ' ', strip_tags($cell))), $cells[1]);
    }, $rows[1]);
}

it('shows the Kehadiran tab to the event organizer and admins', function (string $actor) {
    $user = $actor === 'admin' ? User::factory()->admin()->create() : $this->organizer;

    $this->actingAs($user)
        ->get(route('manage.events.attendance', $this->event))
        ->assertOk()
        ->assertViewIs('manage.attendance.index')
        ->assertSee('<title>Seminar Karier - Kehadiran - Kelola kegiatan - Event Hub</title>', false)
        ->assertSee('<h1 class="h2 mb-2">Seminar Karier</h1>', false)
        ->assertSee('id="'.($actor === 'admin' ? 'cancel-event-modal' : 'request-cancel-modal').'"', false)
        ->assertSee('Kode hadir')
        ->assertSee('Belum ada kode hadir.')
        ->assertSee('Buat kode')
        ->assertDontSee('Kode lama tidak berlaku lagi')
        ->assertSee('<time datetime="2026-12-16T13:00:00+07:00">Rabu, 16 Desember 2026 13.00–16.00 WIB</time>', false)
        ->assertDontSee('kali per menit')
        ->assertSee('Daftar hadir (0)')
        ->assertSee('Belum ada peserta yang tercatat hadir')
        ->assertSee('Peserta yang tercatat hadir akan tampil di sini.');
})->with(['organizer', 'admin']);

it('includes the replacement warning in help text only when a code exists', function () {
    $this->actingAs($this->organizer)
        ->get(route('manage.events.attendance', $this->event))
        ->assertOk()
        ->assertDontSee('Kode lama tidak berlaku lagi');

    $this->event->forceFill(['attendance_code' => 'K7Q2PX'])->save();

    $this->actingAs($this->organizer)
        ->get(route('manage.events.attendance', $this->event))
        ->assertOk()
        ->assertSee('Kode lama tidak berlaku lagi setelah Buat kode baru.');
});

it('forbids other organizers and participants from opening the Kehadiran tab', function (string $state) {
    $this->actingAs(User::factory()->{$state}()->create())
        ->get(route('manage.events.attendance', $this->event))
        ->assertForbidden();
})->with(['organizer', 'student']);

it('forbids a registered participant of the event from opening the Kehadiran tab', function () {
    $registration = Registration::factory()->for($this->event)->create();

    $this->actingAs($registration->user)
        ->get(route('manage.events.attendance', $this->event))
        ->assertForbidden();
});

it('redirects guests to the login page', function () {
    $this->get(route('manage.events.attendance', $this->event))->assertRedirect(route('login'));
    $this->post(route('manage.events.attendance-code', $this->event))->assertRedirect(route('login'));
});

it('shows the Kehadiran tab link with the attended count and marks the open tab', function (string $route, string $active) {
    Registration::factory()->for($this->event)->attended('2026-12-16 13:15:00')->create();
    Registration::factory()->for($this->event)->create();
    Registration::factory()->for($this->event)->create(['status' => 'waitlisted']);
    Registration::factory()->for(Event::factory()->for($this->organizer, 'organizer')->create())->attended('2026-12-16 13:15:00')->create();

    $response = $this->actingAs($this->organizer)->get(route($route, $this->event))->assertOk();

    preg_match('/<nav class="eh-tabs.*?<\/nav>/s', $response->getContent(), $tabs);
    preg_match_all('/<a class="active"\s+aria-current="page"[^>]*>([^<]+)<\/a>/', $tabs[0], $current);

    expect($tabs[0])->toContain('>Ringkasan</a>', '>Pendaftar (2)</a>', '>Kehadiran (1)</a>')
        ->and($current[1])->toBe([$active]);
})->with([
    'Ringkasan' => ['manage.events.show', 'Ringkasan'],
    'Pendaftar' => ['manage.events.registrations', 'Pendaftar (2)'],
    'Kehadiran' => ['manage.events.attendance', 'Kehadiran (1)'],
]);

it('creates the first attendance code for upcoming and ongoing events', function (string $actor, string $status) {
    $event = attendanceEvent($this->organizer, $status);
    $user = $actor === 'admin' ? User::factory()->admin()->create() : $this->organizer;

    $this->actingAs($user)
        ->post(route('manage.events.attendance-code', $event))
        ->assertRedirect(route('manage.events.attendance', $event))
        ->assertSessionHas('success', 'Kode hadir dibuat.');

    $code = $event->fresh()->attendance_code;
    $display = substr($code, 0, 3).'-'.substr($code, 3);

    expect($code)->toBeString()
        ->toHaveLength(6)
        ->toMatch('/^['.Event::ATTENDANCE_CODE_ALPHABET.']{6}$/')
        ->not->toMatch('/[0O1I]/')
        ->not->toContain('-')
        ->and($event->fresh()->attendance_code_display)->toBe($display);

    $this->actingAs($user)
        ->get(route('manage.events.attendance', $event))
        ->assertOk()
        ->assertSee($display)
        ->assertSee('Buat kode baru')
        ->assertDontSee('Belum ada kode hadir.');

    Notification::assertNothingSent();
})->with(['organizer', 'admin'])->with(['upcoming', 'ongoing']);

it('replaces the existing attendance code when regenerated', function () {
    $this->event->forceFill(['attendance_code' => 'K7Q2PX'])->save();

    $this->actingAs($this->organizer)
        ->post(route('manage.events.attendance-code', $this->event))
        ->assertRedirect(route('manage.events.attendance', $this->event))
        ->assertSessionHas('success', 'Kode hadir baru dibuat.');

    $newCode = $this->event->fresh()->attendance_code;
    $newDisplay = substr($newCode, 0, 3).'-'.substr($newCode, 3);

    expect($newCode)->not->toBe('K7Q2PX')
        ->toHaveLength(6)
        ->toMatch('/^['.Event::ATTENDANCE_CODE_ALPHABET.']{6}$/');

    $this->actingAs($this->organizer)
        ->get(route('manage.events.attendance', $this->event))
        ->assertOk()
        ->assertSee($newDisplay)
        ->assertDontSee('K7Q-2PX');

    Notification::assertNothingSent();
});

it('forbids regenerating the code and hides the button for finished and cancelled events', function (string $status, string $message) {
    $event = attendanceEvent($this->organizer, $status, ['attendance_code' => 'K7Q2PX']);

    $this->actingAs($this->organizer)
        ->post(route('manage.events.attendance-code', $event))
        ->assertForbidden();

    expect($event->fresh()->attendance_code)->toBe('K7Q2PX');

    $this->actingAs($this->organizer)
        ->get(route('manage.events.attendance', $event))
        ->assertOk()
        ->assertSee('K7Q-2PX')
        ->assertSee($message)
        ->assertDontSee('Buat kode')
        ->assertDontSee('Buat kode baru')
        ->assertDontSee('Kode lama tidak berlaku lagi');
})->with([
    'finished' => ['finished', 'Kegiatan sudah selesai, jadi kode hadir tidak bisa dibuat atau diganti.'],
    'cancelled' => ['cancelled', 'Kegiatan dibatalkan, jadi kode hadir tidak bisa dibuat atau diganti.'],
]);

it('shows Belum ada kode hadir without a button when a finished or cancelled event has no code', function (string $status, string $message) {
    $event = attendanceEvent($this->organizer, $status, ['attendance_code' => null]);

    $this->actingAs($this->organizer)
        ->get(route('manage.events.attendance', $event))
        ->assertOk()
        ->assertSee('Belum ada kode hadir.')
        ->assertSee($message)
        ->assertDontSee('Buat kode')
        ->assertDontSee('Buat kode baru')
        ->assertDontSee('Kode lama tidak berlaku lagi');
})->with([
    'finished' => ['finished', 'Kegiatan sudah selesai, jadi kode hadir tidak bisa dibuat atau diganti.'],
    'cancelled' => ['cancelled', 'Kegiatan dibatalkan, jadi kode hadir tidak bisa dibuat atau diganti.'],
]);

it('forbids other organizers and participants from generating or replacing the code', function (string $state) {
    $this->event->forceFill(['attendance_code' => 'K7Q2PX'])->save();

    $this->actingAs(User::factory()->{$state}()->create())
        ->post(route('manage.events.attendance-code', $this->event))
        ->assertForbidden();

    expect($this->event->fresh()->attendance_code)->toBe('K7Q2PX');
})->with(['organizer', 'student']);

it('never includes the attendance code in event JSON or array output', function () {
    $this->event->forceFill(['attendance_code' => 'K7Q2PX'])->save();
    $fresh = $this->event->fresh();

    expect($fresh->toArray())->not->toHaveKey('attendance_code')
        ->and($fresh->toJson())->not->toContain('attendance_code')
        ->and($fresh->toJson())->not->toContain('K7Q2PX');
});

it('does not lazy load on the Kehadiran tab', function () {
    $event = attendanceEvent($this->organizer, 'ongoing');
    attendanceRecord($event, 'Budi Santoso', ['attended_at' => '2026-12-06 09:15:00']);
    attendanceRecord($event, 'Siti Rahma', ['attended_at' => '2026-12-06 09:20:00']);

    $this->withoutExceptionHandling()
        ->actingAs($this->organizer)
        ->get(route('manage.events.attendance', $event))
        ->assertOk();
});

it('returns 404 for an unknown event', function () {
    $this->actingAs($this->organizer)
        ->get(route('manage.events.attendance', 999999))
        ->assertNotFound();
});

it('limits creating or replacing the attendance code to 10 a minute', function () {
    for ($i = 0; $i < 10; $i++) {
        $this->actingAs($this->organizer)
            ->post(route('manage.events.attendance-code', $this->event))
            ->assertRedirect(route('manage.events.attendance', $this->event));
    }

    $currentCode = $this->event->fresh()->attendance_code;

    $this->actingAs($this->organizer)
        ->post(route('manage.events.attendance-code', $this->event))
        ->assertTooManyRequests();

    expect($this->event->fresh()->attendance_code)->toBe($currentCode);
});

it('lists everyone who is present, latest first', function () {
    $event = attendanceEvent($this->organizer, 'ongoing', [
        'starts_at' => '2026-12-06 09:00:00',
        'ends_at' => '2026-12-06 12:00:00',
    ]);

    attendanceRecord($event, 'Budi Santoso', ['attended_at' => '2026-12-06 09:20:00']);
    attendanceRecord($event, 'Rina Wulandari', ['attended_at' => '2026-12-06 09:10:00'], 'staff');
    attendanceRecord($event, 'Andi Pratama', ['attended_at' => '2026-12-06 09:20:00'], 'publicParticipant');
    attendanceRecord($event, 'Belum Hadir', ['attended_at' => null]);
    attendanceRecord($event, 'Peserta Antrean', ['status' => 'waitlisted']);
    Attendance::factory()->for($event)->for(User::factory()->publicParticipant()->create(['name' => 'Fajar Nugroho', 'email' => 'fajar@example.com']))
        ->create(['source' => 'manual', 'recorded_by' => $this->organizer->id, 'attended_at' => '2026-12-06 09:40:00']);
    Attendance::factory()->for($event)->walkIn()
        ->create(['name' => 'Hartono', 'participant_type' => 'staff', 'institution' => 'Fakultas Teknik', 'attended_at' => '2026-12-06 09:30:00']);
    attendanceRecord(attendanceEvent($this->organizer, 'ongoing'), 'Peserta Lain', ['attended_at' => '2026-12-06 09:05:00']);

    $response = $this->actingAs($this->organizer)
        ->get(route('manage.events.attendance', $event))
        ->assertOk()
        ->assertSee('Daftar hadir (5)')
        ->assertSee('<time datetime="2026-12-06T09:10:00+07:00">', false)
        ->assertSee('Data kehadiran bisa diubah sampai <time datetime="2026-12-13T23:59:59+07:00">Minggu, 13 Desember 2026 23.59 WIB</time>.', false)
        ->assertDontSee('Belum Hadir')
        ->assertDontSee('Peserta Antrean')
        ->assertDontSee('Peserta Lain');

    $emails = $event->registrations()->with('user')->get()->pluck('user.email', 'user.name');

    expect(attendeeRows($response))->toBe([
        ['Fajar Nugroho Tanpa pendaftaran fajar@example.com', 'Umum', 'Dicatat pengelola', $this->organizer->name, '6 Des 2026 09.40 WIB', 'Hapus'],
        ['Hartono Tanpa pendaftaran Tanpa akun, Fakultas Teknik', 'Dosen/Staf', 'Dicatat pengelola', '–Tidak ada data', '6 Des 2026 09.30 WIB', 'Hapus'],
        ['Andi Pratama '.$emails['Andi Pratama'], 'Umum', 'Kode hadir', '–Tidak ada data', '6 Des 2026 09.20 WIB', 'Batalkan kehadiran'],
        ['Budi Santoso '.$emails['Budi Santoso'], 'Mahasiswa', 'Kode hadir', '–Tidak ada data', '6 Des 2026 09.20 WIB', 'Batalkan kehadiran'],
        ['Rina Wulandari '.$emails['Rina Wulandari'], 'Dosen/Staf', 'Kode hadir', '–Tidak ada data', '6 Des 2026 09.10 WIB', 'Batalkan kehadiran'],
    ]);
});

it('escapes attendee names in the table and cancel modal', function () {
    $event = attendanceEvent($this->organizer, 'ongoing');
    attendanceRecord($event, '<b>Budi</b>', ['attended_at' => '2026-12-06 09:15:00']);

    $this->actingAs($this->organizer)
        ->get(route('manage.events.attendance', $event))
        ->assertOk()
        ->assertSee('&lt;b&gt;Budi&lt;/b&gt;', false)
        ->assertSee('&lt;b&gt;Budi&lt;/b&gt; dihapus dari daftar hadir.', false)
        ->assertDontSee('<b>Budi</b>', false);
});

it('paginates attendees at 15 per page and keeps the full total in the heading', function () {
    $event = attendanceEvent($this->organizer, 'ongoing');

    foreach (range(1, 16) as $number) {
        attendanceRecord($event, 'Peserta '.$number, [
            'attended_at' => Carbon::parse('2026-12-06 09:00:00')->addMinutes($number),
        ]);
    }

    $first = $this->actingAs($this->organizer)
        ->get(route('manage.events.attendance', $event))
        ->assertOk()
        ->assertSee('Daftar hadir (16)')
        ->assertSee(e(route('manage.events.attendance', [$event, 'page' => 2])), false);

    $second = $this->get(route('manage.events.attendance', [$event, 'page' => 2]))
        ->assertOk()
        ->assertSee('Daftar hadir (16)');

    expect(attendeeRows($first))->toHaveCount(15)
        ->and(attendeeRows($second))->toHaveCount(1)
        ->and(attendeeRows($second)[0][0])->toStartWith('Peserta 1 ');
});

it('shows an empty state when nobody has attended', function () {
    $this->actingAs($this->organizer)
        ->get(route('manage.events.attendance', $this->event))
        ->assertOk()
        ->assertSee('Daftar hadir (0)')
        ->assertSee('Belum ada peserta yang tercatat hadir')
        ->assertSee('Peserta yang tercatat hadir akan tampil di sini.')
        ->assertDontSee('<table', false);
});

it('says when attendance can be changed', function (string $now, string $note, bool $form) {
    $this->travelTo($now);

    $response = $this->actingAs($this->organizer)->get(route('manage.events.attendance', $this->event))->assertSee($note, false);

    $form ? $response->assertSee('Tambah peserta tanpa pendaftaran') : $response->assertDontSee('Tambah peserta tanpa pendaftaran');
})->with([
    'too early' => ['2026-12-16 11:59:59', 'Kehadiran bisa dicatat mulai <time datetime="2026-12-16T12:00:00+07:00">Rabu, 16 Desember 2026 12.00 WIB</time>.', false],
    'one hour before the start' => ['2026-12-16 12:00:00', 'Data kehadiran bisa diubah sampai <time datetime="2026-12-23T23:59:59+07:00">Rabu, 23 Desember 2026 23.59 WIB</time>.', true],
    'after the review period' => ['2026-12-24 00:00:00', 'Data kehadiran tidak bisa diubah lagi sejak <time datetime="2026-12-23T23:59:59+07:00">Rabu, 23 Desember 2026 23.59 WIB</time>.', false],
]);

it('lets the event organizer and admins cancel a recorded attendance', function (string $actor) {
    $event = attendanceEvent($this->organizer, 'ongoing');
    $registration = attendanceRecord($event, 'Budi Santoso', ['attended_at' => '2026-12-06 09:15:00']);
    $user = $actor === 'admin' ? User::factory()->admin()->create() : $this->organizer;

    $this->actingAs($user)
        ->delete(route('manage.events.attendance.destroy', [$event, $registration->findAttendance()]))
        ->assertRedirect(route('manage.events.attendance', $event))
        ->assertSessionHas('success', 'Kehadiran Budi Santoso dibatalkan.');

    expect($registration->findAttendance())->toBeNull();
    Notification::assertNothingSent();
})->with(['organizer', 'admin']);

it('forbids other organizers and participants from cancelling attendance and redirects guests', function (?string $actor) {
    $event = attendanceEvent($this->organizer, 'ongoing');
    $registration = attendanceRecord($event, 'Budi Santoso', ['attended_at' => '2026-12-06 09:15:00']);

    if ($actor === null) {
        $this->delete(route('manage.events.attendance.destroy', [$event, $registration->findAttendance()]))
            ->assertRedirect(route('login'));
    } else {
        $this->actingAs(User::factory()->{$actor}()->create())
            ->delete(route('manage.events.attendance.destroy', [$event, $registration->findAttendance()]))
            ->assertForbidden();
    }

    expect($registration->findAttendance())->not->toBeNull();
})->with([
    'guest' => [null],
    'other organizer' => ['organizer'],
    'participant' => ['student'],
]);

it('enforces the cancel attendance time window', function (string $now, ?string $cancelledAt, bool $allowed) {
    $event = Event::factory()->for($this->organizer, 'organizer')->create([
        'starts_at' => '2026-12-16 13:00:00',
        'ends_at' => '2026-12-16 16:00:00',
        'cancelled_at' => $cancelledAt,
    ]);
    $registration = attendanceRecord($event, 'Budi Santoso', ['attended_at' => '2026-12-16 13:15:00']);

    $this->travelTo(Carbon::parse($now));

    $response = $this->actingAs($this->organizer)
        ->delete(route('manage.events.attendance.destroy', [$event, $registration->findAttendance()]));

    if ($allowed) {
        $response->assertRedirect(route('manage.events.attendance', $event))
            ->assertSessionHas('success', 'Kehadiran Budi Santoso dibatalkan.');
        expect($registration->findAttendance())->toBeNull();
    } else {
        $response->assertForbidden();
        expect($registration->findAttendance())->not->toBeNull();
    }
})->with([
    'too early' => ['2026-12-16 11:59:59', null, false],
    'during event' => ['2026-12-16 14:00:00', null, true],
    'when the review period ends' => ['2026-12-23 23:59:59', null, true],
    'after the review period' => ['2026-12-24 00:00:00', null, false],
    'cancelled event' => ['2026-12-16 14:00:00', '2026-12-16 13:30:00', false],
]);

it('shows dashes instead of cancel buttons and omits modals when attendance cannot be changed', function (string $status) {
    $event = attendanceEvent($this->organizer, $status);
    attendanceRecord($event, 'Budi Santoso', ['attended_at' => $event->starts_at->copy()->addMinutes(10)]);
    $this->travelTo($event->review_closes_at->copy()->addMinute());

    $response = $this->actingAs($this->organizer)
        ->get(route('manage.events.attendance', $event))
        ->assertOk()
        ->assertSee('<span class="eh-table-empty"><span aria-hidden="true">–</span><span class="visually-hidden">Tidak ada data</span></span>', false)
        ->assertDontSee('cancel-attendance-');

    expect(last(attendeeRows($response)[0]))->toBe('–Tidak ada data');
})->with(['finished', 'cancelled']);

it('returns 404 when cancelling an attendance of another event', function () {
    $event = attendanceEvent($this->organizer, 'ongoing');
    $otherEvent = attendanceEvent($this->organizer, 'ongoing');
    $otherRegistration = attendanceRecord($otherEvent, 'Budi Santoso', ['attended_at' => '2026-12-06 09:15:00']);

    $this->actingAs($this->organizer)
        ->delete(route('manage.events.attendance.destroy', [$event, $otherRegistration->findAttendance()]))
        ->assertNotFound();

    expect($otherRegistration->findAttendance())->not->toBeNull();
});

it('limits cancelling attendance to 10 a minute', function () {
    $event = attendanceEvent($this->organizer, 'ongoing');
    $registrations = collect(range(1, 11))->map(
        fn (int $number) => attendanceRecord($event, 'Peserta '.$number, ['attended_at' => '2026-12-06 09:15:00']),
    );

    foreach ($registrations->take(10) as $registration) {
        $this->actingAs($this->organizer)
            ->delete(route('manage.events.attendance.destroy', [$event, $registration->findAttendance()]))
            ->assertRedirect(route('manage.events.attendance', $event));
    }

    $this->actingAs($this->organizer)
        ->delete(route('manage.events.attendance.destroy', [$event, $registrations->last()->findAttendance()]))
        ->assertTooManyRequests();

    expect($registrations->last()->findAttendance()->attended_at)->not->toBeNull();
});

it('has no duplicate id attributes on the Kehadiran page with several attendees', function () {
    $event = attendanceEvent($this->organizer, 'ongoing');
    $registrations = collect(range(1, 3))->map(
        fn (int $number) => attendanceRecord($event, 'Peserta '.$number, ['attended_at' => '2026-12-06 09:15:00']),
    );

    $response = $this->actingAs($this->organizer)
        ->get(route('manage.events.attendance', $event))
        ->assertOk();

    preg_match_all('/\bid="([^"]+)"/', $response->getContent(), $matches);

    expect($matches[1])->toContain(...$registrations->map(fn ($r) => 'cancel-attendance-'.$r->findAttendance()->id)->all())
        ->and(count($matches[1]))->toBe(count(array_unique($matches[1])));
});

it('lets a participant enter the attendance code again after cancellation while the event is ongoing', function () {
    $event = attendanceEvent($this->organizer, 'ongoing', ['attendance_code' => 'K7Q2PX']);
    $registration = attendanceRecord($event, 'Budi Santoso', ['attended_at' => '2026-12-06 09:15:00']);

    $this->actingAs($this->organizer)
        ->delete(route('manage.events.attendance.destroy', [$event, $registration->findAttendance()]))
        ->assertRedirect(route('manage.events.attendance', $event))
        ->assertSessionHas('success', 'Kehadiran Budi Santoso dibatalkan.');

    expect($registration->findAttendance())->toBeNull();

    $recorded = app(AttendanceService::class)->recordWithCode($registration->user, $event, 'K7Q2PX');

    expect($recorded->attended_at->format('Y-m-d H:i:s'))->toBe('2026-12-06 10:00:00')
        ->and($registration->findAttendance()->attended_at->format('Y-m-d H:i:s'))->toBe('2026-12-06 10:00:00');
});
