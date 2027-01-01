<?php

use App\Models\Event;
use App\Models\Registration;
use App\Models\Review;
use App\Models\User;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Testing\TestResponse;

beforeEach(function () {
    $this->travelTo(Carbon::parse('2026-12-06 10:00:00'));
    $this->user = User::factory()->student()->create();
});

/**
 * Register the user for a three-hour event that starts at the given time.
 */
function myEvent(User $user, string $title, string $startsAt, array $eventAttributes = [], array $registrationAttributes = []): Registration
{
    $start = Carbon::parse($startsAt);

    $event = Event::factory()->create([
        'title' => $title,
        'starts_at' => $start,
        'ends_at' => $start->copy()->addHours(3),
        'registration_closes_at' => $start->copy()->subDay(),
        ...$eventAttributes,
    ]);

    // attended_at is not a column of the registration, so it becomes an attendance.
    return Registration::factory()
        ->for($event)
        ->for($user)
        ->when(isset($registrationAttributes['attended_at']), fn ($factory) => $factory->attended($registrationAttributes['attended_at']))
        ->create(Arr::except($registrationAttributes, 'attended_at'));
}

/**
 * Read the table as event title => labelled cells.
 *
 * @return array<string, array<string, string>>
 */
function myEventRows(TestResponse $response): array
{
    preg_match('/<tbody>(.*?)<\/tbody>/s', $response->getContent(), $body);
    preg_match_all('/<tr>(.*?)<\/tr>/s', $body[1] ?? '', $rows);

    return collect($rows[1])->mapWithKeys(function (string $row) {
        preg_match('/<a [^>]*>(.*?)<\/a>/s', $row, $title);
        preg_match_all('/<td data-label="([^"]+)"[^>]*>(.*?)<\/td>/s', $row, $cells);

        return [$title[1] => array_combine(
            $cells[1],
            array_map(fn (string $cell) => trim(preg_replace('/\s+/', ' ', strip_tags($cell))), $cells[2]),
        )];
    })->all();
}

it('shows upcoming and ongoing events by default, soonest first', function () {
    $later = myEvent($this->user, 'Lomba Poster', '2026-12-20 08:00:00');
    myEvent($this->user, 'Seminar Karier', '2026-12-16 13:00:00');
    myEvent($this->user, 'Workshop Fotografi', '2026-12-06 09:00:00', [], ['attended_at' => '2026-12-06 09:30:00']);
    myEvent($this->user, 'Ends now', '2026-12-06 07:00:00');
    myEvent($this->user, 'Cancelled', '2026-12-17 13:00:00', ['cancelled_at' => '2026-12-05 10:00:00']);

    $response = $this->actingAs($this->user)->get(route('my-events.index'))
        ->assertOk()
        ->assertViewIs('registrations.index')
        ->assertSee('<title>Kegiatan saya - Event Hub</title>', false)
        ->assertSee('<caption class="visually-hidden">Kegiatan yang Anda daftar</caption>', false)
        ->assertSee(route('events.show', $later->event))
        ->assertSee($later->event->organizer->name)
        ->assertSee('<time datetime="2026-12-16T13:00:00+07:00">', false);

    expect(myEventRows($response))->toBe([
        'Workshop Fotografi' => ['Waktu' => '6 Des 2026 09.00 WIB', 'Status' => 'Terdaftar', 'Kehadiran' => 'Hadir'],
        'Seminar Karier' => ['Waktu' => '16 Des 2026 13.00 WIB', 'Status' => 'Terdaftar', 'Kehadiran' => '–Tidak ada data'],
        'Lomba Poster' => ['Waktu' => '20 Des 2026 08.00 WIB', 'Status' => 'Terdaftar', 'Kehadiran' => '–Tidak ada data'],
    ]);
});

it('shows finished and cancelled events in Riwayat, newest first', function () {
    myEvent($this->user, 'Not attended', '2026-12-01 13:00:00');
    myEvent($this->user, 'Attended', '2026-12-02 13:00:00', [], ['attended_at' => '2026-12-02 13:30:00']);
    myEvent($this->user, 'Ends now', '2026-12-06 07:00:00');
    myEvent($this->user, 'Cancelled', '2026-12-17 13:00:00', ['cancelled_at' => '2026-12-05 10:00:00']);
    myEvent($this->user, 'Upcoming', '2026-12-16 13:00:00');

    $response = $this->actingAs($this->user)->get(route('my-events.index', ['tab' => 'riwayat']))
        ->assertOk()
        ->assertSee('<caption class="visually-hidden">Riwayat kegiatan</caption>', false);

    // Beri ulasan appears twice because each width has its own link
    expect(myEventRows($response))->toBe([
        'Cancelled' => ['Waktu' => '17 Des 2026 13.00 WIB', 'Status' => 'Kegiatan dibatalkan', 'Kehadiran' => '–Tidak ada data', 'Aksi' => '–Tidak ada data'],
        'Ends now' => ['Waktu' => '6 Des 2026 07.00 WIB', 'Status' => 'Terdaftar', 'Kehadiran' => 'Belum tercatat', 'Aksi' => 'Ajukan kehadiran susulan'],
        'Attended' => ['Waktu' => '2 Des 2026 13.00 WIB', 'Status' => 'Terdaftar', 'Kehadiran' => 'Hadir', 'Aksi' => 'Beri ulasan Beri ulasan'],
        'Not attended' => ['Waktu' => '1 Des 2026 13.00 WIB', 'Status' => 'Terdaftar', 'Kehadiran' => 'Belum tercatat', 'Aksi' => '–Tidak ada data'],
    ]);
});

it('falls back to Terdaftar for an unknown tab', function (string|array $tab) {
    $this->actingAs($this->user)->get(route('my-events.index', ['tab' => $tab]))
        ->assertOk()
        ->assertViewHas('tab', 'terdaftar');
})->with([
    'unknown value' => ['dibatalkan'],
    'array' => [['riwayat']],
]);

it('hides waitlisted rows and the registrations of others', function (string $tab, string $startsAt) {
    myEvent($this->user, 'Mine', $startsAt);
    myEvent($this->user, 'Waitlisted', $startsAt, [], ['status' => 'waitlisted']);
    myEvent(User::factory()->student()->create(), 'Not mine', $startsAt);

    $response = $this->actingAs($this->user)->get(route('my-events.index', ['tab' => $tab]))
        ->assertViewHas('counts', ['terdaftar' => 0, 'antrean' => $tab === 'terdaftar' ? 1 : 0, 'riwayat' => 0, $tab => 1]);

    expect(array_keys(myEventRows($response)))->toBe(['Mine']);
})->with([
    'Terdaftar' => ['terdaftar', '2026-12-16 13:00:00'],
    'Riwayat' => ['riwayat', '2026-12-01 13:00:00'],
]);

it('shows the open waitlists with the place of the participant in the Antrean tab', function () {
    $first = myEvent(User::factory()->student()->create(), 'Full', '2026-12-16 13:00:00', [], ['status' => 'waitlisted']);
    Registration::factory()->for($first->event)->for($this->user)->create(['status' => 'waitlisted']);
    myEvent($this->user, 'Sooner', '2026-12-10 13:00:00', [], ['status' => 'waitlisted']);
    myEvent($this->user, 'Registered', '2026-12-16 13:00:00');
    myEvent($this->user, 'Cancelled', '2026-12-17 13:00:00', ['cancelled_at' => '2026-12-05 10:00:00'], ['status' => 'waitlisted']);
    myEvent($this->user, 'Registration closed', '2026-12-07 08:00:00', [], ['status' => 'waitlisted']);

    $response = $this->actingAs($this->user)->get(route('my-events.index', ['tab' => 'antrean']))->assertSee('Antrean (2)');

    expect(myEventRows($response))->toBe([
        'Sooner' => ['Waktu' => '10 Des 2026 13.00 WIB', 'Status' => 'Antrean nomor 1', 'Kehadiran' => '–Tidak ada data'],
        'Full' => ['Waktu' => '16 Des 2026 13.00 WIB', 'Status' => 'Antrean nomor 2', 'Kehadiran' => '–Tidak ada data'],
    ]);
});

it('explains an empty Antrean tab', function () {
    $this->actingAs($this->user)->get(route('my-events.index', ['tab' => 'antrean']))
        ->assertSee('Belum ada antrean')
        ->assertSee('Kegiatan yang antreannya Anda ikuti akan tampil di sini.');
});

it('shows the counts of both tabs and marks the current one', function (string $tab, string $active) {
    myEvent($this->user, 'Upcoming', '2026-12-16 13:00:00');
    myEvent($this->user, 'Finished', '2026-12-01 13:00:00');
    myEvent($this->user, 'Cancelled', '2026-12-17 13:00:00', ['cancelled_at' => '2026-12-05 10:00:00']);

    $response = $this->actingAs($this->user)->get(route('my-events.index', ['tab' => $tab]))
        ->assertSee('Terdaftar (1)')
        ->assertSee('Riwayat (2)');

    preg_match('/<nav class="eh-tabs.*?<\/nav>/s', $response->getContent(), $tabs);

    expect(preg_match_all('/<a class="active"\s+aria-current="page"[^>]*>([^<]+)<\/a>/', $tabs[0], $current))->toBe(1)
        ->and($current[1])->toBe([$active]);
})->with([
    'Terdaftar' => ['terdaftar', 'Terdaftar (1)'],
    'Riwayat' => ['riwayat', 'Riwayat (2)'],
]);

it('shows 15 per page and keeps the tab in the page links', function () {
    foreach (range(1, 16) as $day) {
        myEvent($this->user, "Event {$day}", Carbon::parse('2026-11-01 13:00:00')->addDays($day)->toDateTimeString());
    }

    $first = $this->actingAs($this->user)->get(route('my-events.index', ['tab' => 'riwayat']))
        ->assertSee('Riwayat (16)')
        ->assertSee(e(route('my-events.index', ['tab' => 'riwayat', 'page' => 2])), false);
    $second = $this->get(route('my-events.index', ['tab' => 'riwayat', 'page' => 2]));

    expect(myEventRows($first))->toHaveCount(15)
        ->and(array_keys(myEventRows($second)))->toBe(['Event 1']);
});

it('shows an empty state on each tab', function () {
    $this->actingAs($this->user)->get(route('my-events.index'))
        ->assertSee('Belum ada pendaftaran')
        ->assertSee('Kegiatan yang Anda daftar akan tampil di sini.')
        ->assertSee('<a class="btn btn-primary" href="'.route('home').'">Lihat kegiatan</a>', false)
        ->assertDontSee('<table', false);

    $this->get(route('my-events.index', ['tab' => 'riwayat']))
        ->assertSee('Belum ada riwayat')
        ->assertSee('Kegiatan yang sudah selesai atau dibatalkan akan tampil di sini.')
        ->assertDontSee('Lihat kegiatan')
        ->assertDontSee('<table', false);
});

it('forbids organizers and admins', function (string $role) {
    $this->actingAs(User::factory()->{$role}()->create())
        ->get(route('my-events.index'))
        ->assertForbidden();
})->with(['organizer', 'admin']);

it('redirects guests to the login page', function () {
    $this->get(route('my-events.index'))->assertRedirect(route('login'));
});

it('redirects unverified participants to the verification notice', function () {
    $this->actingAs(User::factory()->student()->unverified()->create())
        ->get(route('my-events.index'))
        ->assertRedirect(route('verification.notice'));
});

it('shows the menu link to participants only', function (string $state, bool $visible) {
    $response = $this->actingAs(User::factory()->{$state}()->create())->get(route('home'));

    $visible
        ? $response->assertSee('href="'.route('my-events.index').'">Kegiatan saya</a>', false)
        : $response->assertDontSee('Kegiatan saya');
})->with([
    'student' => ['student', true],
    'staff' => ['staff', true],
    'public participant' => ['publicParticipant', true],
    'organizer' => ['organizer', false],
    'admin' => ['admin', false],
]);

it('marks the menu link as the current page', function () {
    $response = $this->actingAs($this->user)->get(route('my-events.index'));

    expect($response->getContent())
        ->toMatch('/<a class="dropdown-item active"\s+aria-current="page"\s+href="'.preg_quote(route('my-events.index'), '/').'">Kegiatan saya<\/a>/');
});

it('does not lazy load', function () {
    // Laravel reports lazy loading only for models from a result of two or more rows.
    myEvent($this->user, 'First', '2026-12-16 13:00:00');
    myEvent($this->user, 'Second', '2026-12-17 13:00:00');

    $this->withoutExceptionHandling()
        ->actingAs($this->user)
        ->get(route('my-events.index'))
        ->assertOk();
});

it('has no Aksi column or cancel button on the Terdaftar tab', function () {
    myEvent($this->user, 'Upcoming', '2026-12-16 13:00:00');

    $this->actingAs($this->user)->get(route('my-events.index'))
        ->assertOk()
        ->assertDontSee('<th scope="col" class="eh-col-fit">Aksi</th>', false)
        ->assertDontSee('cancel-registration-')
        ->assertDontSee('Batalkan pendaftaran');
});

it('shows the Aksi column in Riwayat without a cancel button', function () {
    myEvent($this->user, 'Finished', '2026-12-01 13:00:00');
    myEvent($this->user, 'Cancelled', '2026-12-17 13:00:00', ['cancelled_at' => '2026-12-05 10:00:00']);

    $this->actingAs($this->user)->get(route('my-events.index', ['tab' => 'riwayat']))
        ->assertOk()
        ->assertSee('<th scope="col" class="eh-col-fit">Aksi</th>', false)
        ->assertDontSee('cancel-registration-');
});

it('shows the attendance status in the Kehadiran cell on each tab', function (string $tab, array $expected) {
    myEvent($this->user, 'Ongoing Attended', '2026-12-06 09:00:00', [], ['attended_at' => '2026-12-06 09:15:00']);
    myEvent($this->user, 'Ongoing Not Attended', '2026-12-06 09:30:00');
    myEvent($this->user, 'Upcoming Event', '2026-12-16 13:00:00');
    myEvent($this->user, 'Finished Attended', '2026-12-02 13:00:00', [], ['attended_at' => '2026-12-02 13:30:00']);
    myEvent($this->user, 'Finished Not Attended', '2026-12-01 13:00:00');
    myEvent($this->user, 'Cancelled With Timestamp', '2026-12-17 13:00:00', ['cancelled_at' => '2026-12-05 10:00:00'], ['attended_at' => '2026-12-17 13:15:00']);

    $response = $this->actingAs($this->user)
        ->get(route('my-events.index', $tab === 'riwayat' ? ['tab' => 'riwayat'] : []))
        ->assertOk();

    $attendanceByTitle = collect(myEventRows($response))
        ->map(fn (array $cells) => $cells['Kehadiran'])
        ->all();

    expect($attendanceByTitle)->toBe($expected);
})->with([
    'Terdaftar' => ['terdaftar', [
        'Ongoing Attended' => 'Hadir',
        'Ongoing Not Attended' => '–Tidak ada data',
        'Upcoming Event' => '–Tidak ada data',
    ]],
    'Riwayat' => ['riwayat', [
        'Cancelled With Timestamp' => '–Tidak ada data',
        'Finished Attended' => 'Hadir',
        'Finished Not Attended' => 'Belum tercatat',
    ]],
]);

it('shows the review action of each row in Riwayat', function (string $startsAt, array $eventAttributes, array $registrationAttributes, bool $reviewed, string $expectedAction) {
    $registration = myEvent($this->user, 'Target Event', $startsAt, $eventAttributes, $registrationAttributes);

    if ($reviewed) {
        Review::factory()->for($registration->findAttendance())->create();
    }

    $response = $this->actingAs($this->user)
        ->get(route('my-events.index', ['tab' => 'riwayat']))
        ->assertOk();

    expect(myEventRows($response)['Target Event']['Aksi'])->toBe($expectedAction);
    // Beri ulasan appears twice because each width has its own link
})->with([
    'cancelled' => ['2026-12-01 13:00:00', ['cancelled_at' => '2026-11-30 10:00:00'], ['attended_at' => '2026-12-01 13:30:00'], false, '–Tidak ada data'],
    'not attended' => ['2026-12-01 13:00:00', [], [], false, '–Tidak ada data'],
    'just finished' => ['2026-12-06 06:00:00', [], ['attended_at' => '2026-12-06 06:30:00'], false, 'Beri ulasan Beri ulasan'],
    'reviews open' => ['2026-12-02 13:00:00', [], ['attended_at' => '2026-12-02 13:30:00'], false, 'Beri ulasan Beri ulasan'],
    'reviewed while open' => ['2026-12-02 13:00:00', [], ['attended_at' => '2026-12-02 13:30:00'], true, 'Ulasan terkirim'],
    'reviews closed' => ['2026-11-20 13:00:00', [], ['attended_at' => '2026-11-20 13:30:00'], false, 'Masa ulasan berakhir'],
    'reviewed after close' => ['2026-11-20 13:00:00', [], ['attended_at' => '2026-11-20 13:30:00'], true, 'Ulasan terkirim'],
]);

it('links Beri ulasan to the review form on the event detail page', function () {
    $registration = myEvent($this->user, 'Seminar Karier', '2026-12-02 13:00:00', [], ['attended_at' => '2026-12-02 13:30:00']);

    $this->actingAs($this->user)
        ->get(route('my-events.index', ['tab' => 'riwayat']))
        ->assertOk()
        ->assertSee('<a class="btn btn-sm btn-outline-primary d-md-none" href="'.route('events.show', $registration->event).'#ulasan-atas">Beri ulasan</a>', false)
        ->assertSee('<a class="btn btn-sm btn-outline-primary d-none d-md-inline-block" href="'.route('events.show', $registration->event).'#ulasan">Beri ulasan</a>', false);
});

it('shows attendance as status labels', function () {
    myEvent($this->user, 'Finished Attended', '2026-12-02 13:00:00', [], ['attended_at' => '2026-12-02 13:30:00']);
    myEvent($this->user, 'Finished Not Attended', '2026-12-01 13:00:00');
    myEvent($this->user, 'Ongoing Attended', '2026-12-06 09:00:00', [], ['attended_at' => '2026-12-06 09:15:00']);

    $this->actingAs($this->user)
        ->get(route('my-events.index', ['tab' => 'riwayat']))
        ->assertOk()
        ->assertSee('<span class="eh-status eh-status-success">Hadir</span>', false)
        ->assertSee('<span class="eh-status eh-status-neutral">Belum tercatat</span>', false);

    $this->actingAs($this->user)
        ->get(route('my-events.index'))
        ->assertOk()
        ->assertSee('<span class="eh-status eh-status-success">Hadir</span>', false);
});

it('does not lazy load in Riwayat', function () {
    $first = myEvent($this->user, 'First Finished', '2026-12-02 13:00:00', [], ['attended_at' => '2026-12-02 13:30:00']);
    myEvent($this->user, 'Second Finished', '2026-12-01 13:00:00', [], ['attended_at' => '2026-12-01 13:30:00']);
    Review::factory()->for($first->findAttendance())->create();

    $this->withoutExceptionHandling()
        ->actingAs($this->user)
        ->get(route('my-events.index', ['tab' => 'riwayat']))
        ->assertOk();
});

it('does not load the tab script on Kegiatan saya', function () {
    $this->actingAs($this->user)
        ->get(route('my-events.index'))
        ->assertOk()
        ->assertDontSee('js/tabs.js');
});
