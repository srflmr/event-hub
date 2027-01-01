<?php

use App\Models\Attendance;
use App\Models\Event;
use App\Models\Registration;
use App\Models\Review;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Testing\TestResponse;

/**
 * Read the summary figures of a page as label => value.
 *
 * @return array<string, string>
 */
function dashboardSummary(TestResponse $response): array
{
    preg_match_all('/eh-summary-label">(.*?)<\/div>\s*<div class="eh-summary-value">(.*?)<\/div>/s', $response->getContent(), $matches);

    return array_combine($matches[1], array_map(fn (string $value): string => trim(strip_tags($value)), $matches[2]));
}

/**
 * Read the labelled cells of the first table row as label => text.
 *
 * @return array<string, string>
 */
function dashboardFirstRow(TestResponse $response): array
{
    preg_match('/<tbody>(.*?)<\/tr>/s', $response->getContent(), $row);
    preg_match_all('/<td data-label="([^"]+)"[^>]*>(.*?)<\/td>/s', $row[1], $cells);

    return array_combine($cells[1], array_map(fn (string $cell) => trim(preg_replace('/\s+/', ' ', strip_tags($cell))), $cells[2]));
}

/**
 * Create an event of the given status for the organizer.
 */
function dashboardEvent(User $organizer, string $status, array $attributes = []): Event
{
    $factory = Event::factory()->for($organizer, 'organizer');

    return match ($status) {
        'upcoming' => $factory->upcoming()->create($attributes),
        'ongoing' => $factory->create(['starts_at' => now()->subHour(), 'ends_at' => now()->addHour(), ...$attributes]),
        'finished' => $factory->past()->create($attributes),
        'cancelled' => $factory->upcoming()->cancelled()->create($attributes),
    };
}

it('redirects guests to the login page', function () {
    $this->get(route('manage.events.index'))->assertRedirect(route('login'));
});

it('forbids participants', function (string $state) {
    $this->actingAs(User::factory()->{$state}()->create())
        ->get(route('manage.events.index'))
        ->assertForbidden();
})->with(['student', 'staff', 'publicParticipant']);

it('sends an unverified organizer to the verification notice', function () {
    $this->actingAs(User::factory()->organizer()->unverified()->create())
        ->get(route('manage.events.index'))
        ->assertRedirect(route('verification.notice'));
});

it('lists only the events of the organizer', function () {
    $organizer = User::factory()->organizer()->create(['name' => 'UKM Fotografi']);
    dashboardEvent($organizer, 'upcoming', ['title' => 'Pameran Foto Kampus']);
    dashboardEvent(User::factory()->organizer()->create(), 'upcoming', ['title' => 'Lomba Debat Nasional']);

    $this->actingAs($organizer)
        ->get(route('manage.events.index'))
        ->assertOk()
        ->assertViewIs('manage.events.index')
        ->assertSee('Kegiatan yang dikelola - Event Hub')
        ->assertSee('Akun penyelenggara: UKM Fotografi')
        ->assertSee('Pameran Foto Kampus')
        ->assertDontSee('Lomba Debat Nasional');
});

it('sums the figures of the organizer events', function () {
    $organizer = User::factory()->organizer()->create();

    $finished = dashboardEvent($organizer, 'finished');
    foreach ([4, 5] as $rating) {
        $registration = Registration::factory()->for($finished)->attended($finished->starts_at)->create();
        Review::factory()->for($registration->findAttendance())->create(['rating' => $rating]);
    }
    Registration::factory()->for($finished)->create();
    Registration::factory()->for($finished)->create(['status' => 'waitlisted']);
    Attendance::factory()->walkIn()->count(2)->for($finished)->create();

    Registration::factory()->for(dashboardEvent($organizer, 'upcoming'))->create();

    $other = dashboardEvent(User::factory()->organizer()->create(), 'finished');
    $otherRegistration = Registration::factory()->for($other)->attended($other->starts_at)->create();
    Review::factory()->for($otherRegistration->findAttendance())->create(['rating' => 1]);
    Attendance::factory()->walkIn()->for($other)->create();

    $response = $this->actingAs($organizer)->get(route('manage.events.index'))->assertOk();

    expect(dashboardSummary($response))->toBe([
        'Total kegiatan' => '2',
        'Total pendaftar' => '4',
        'Total hadir' => '4',
        'Rata-rata rating' => '4,5 / 5',
    ]);
});

it('shows a dash for the rating when there are no reviews', function () {
    $organizer = User::factory()->organizer()->create();
    dashboardEvent($organizer, 'finished');

    $response = $this->actingAs($organizer)->get(route('manage.events.index'))->assertOk();

    expect(dashboardSummary($response)['Rata-rata rating'])->toBe('–Tidak ada data');
});

it('shows the figures of a finished event', function () {
    $organizer = User::factory()->organizer()->create();
    $event = dashboardEvent($organizer, 'finished', ['quota' => 30]);

    $attended = Registration::factory()->for($event)->attended($event->starts_at)->create();
    Review::factory()->for($attended->findAttendance())->create(['rating' => 4]);
    Registration::factory()->for($event)->create();
    Registration::factory()->count(3)->for($event)->create(['status' => 'waitlisted']);
    Attendance::factory()->walkIn()->count(2)->for($event)->create();

    $response = $this->actingAs($organizer)->get(route('manage.events.index'))->assertOk();

    expect(dashboardFirstRow($response))->toMatchArray([
        'Status' => 'Selesai',
        'Pendaftar' => '2 / 30',
        'Antrean' => '3',
        'Hadir' => '1',
        'Tanpa pendaftaran' => '2',
        'Rating' => '4,0',
    ]);

    $response->assertSee('<div class="eh-table-actions">', false)
        ->assertSee('<a class="btn btn-sm btn-outline-primary" href="'.route('manage.events.show', $event).'">Kelola</a>', false);
});

it('shows dashes for figures of an event that has not started', function (string $status, string $label) {
    $organizer = User::factory()->organizer()->create();
    $event = dashboardEvent($organizer, $status, ['quota' => 30]);
    Registration::factory()->count(2)->for($event)->create();
    Registration::factory()->for($event)->create(['status' => 'waitlisted']);
    Attendance::factory()->walkIn()->for($event)->create();

    $response = $this->actingAs($organizer)->get(route('manage.events.index'))->assertOk();

    expect(dashboardFirstRow($response))->toMatchArray([
        'Status' => $label,
        'Pendaftar' => '2 / 30',
        'Antrean' => '1',
        'Hadir' => '–Tidak ada data',
        'Tanpa pendaftaran' => '–Tidak ada data',
        'Rating' => '–Tidak ada data',
    ]);
})->with([
    'upcoming' => ['upcoming', 'Akan datang'],
    'cancelled' => ['cancelled', 'Dibatalkan'],
]);

it('shows the start date and time in the row', function () {
    $organizer = User::factory()->organizer()->create();
    dashboardEvent($organizer, 'upcoming', [
        'starts_at' => '2026-12-16 13:00:00',
        'ends_at' => '2026-12-16 16:00:00',
        'registration_closes_at' => '2026-12-15 23:59:00',
    ]);

    $this->actingAs($organizer)
        ->get(route('manage.events.index'))
        ->assertOk()
        ->assertSee('<time datetime="2026-12-16T13:00:00+07:00"><span class="eh-date">16 Des 2026</span> <span class="eh-time">13.00 WIB</span></time>', false);
});

it('searches events by title', function () {
    $organizer = User::factory()->organizer()->create();
    dashboardEvent($organizer, 'upcoming', ['title' => 'Seminar Data Science']);
    dashboardEvent($organizer, 'upcoming', ['title' => 'Workshop Fotografi']);

    $this->actingAs($organizer)
        ->get(route('manage.events.index', ['search' => 'data']))
        ->assertOk()
        ->assertSee('Seminar Data Science')
        ->assertDontSee('Workshop Fotografi')
        ->assertSee('1 aktif');
});

it('filters events by status', function (string $status) {
    $organizer = User::factory()->organizer()->create();
    $titles = [
        'upcoming' => 'Kegiatan Alfa',
        'ongoing' => 'Kegiatan Bravo',
        'finished' => 'Kegiatan Charlie',
        'cancelled' => 'Kegiatan Delta',
    ];

    foreach ($titles as $eventStatus => $title) {
        dashboardEvent($organizer, $eventStatus, ['title' => $title]);
    }

    $response = $this->actingAs($organizer)
        ->get(route('manage.events.index', ['status' => $status]))
        ->assertOk()
        ->assertSee($titles[$status]);

    foreach (array_diff_key($titles, [$status => true]) as $title) {
        $response->assertDontSee($title);
    }
})->with(['upcoming', 'ongoing', 'finished', 'cancelled']);

it('rejects an unknown status', function () {
    $organizer = User::factory()->organizer()->create();

    $this->actingAs($organizer)
        ->from(route('manage.events.index'))
        ->get(route('manage.events.index', ['status' => 'archived']))
        ->assertRedirect(route('manage.events.index'))
        ->assertSessionHasErrors('status');
});

it('lists events that have not ended first, soonest first, then ended events newest first', function () {
    $organizer = User::factory()->organizer()->create();
    dashboardEvent($organizer, 'finished', [
        'title' => 'Kegiatan Lama',
        'starts_at' => now()->subDays(10),
        'ends_at' => now()->subDays(10)->addHours(2),
        'registration_closes_at' => now()->subDays(11),
    ]);
    dashboardEvent($organizer, 'upcoming', [
        'title' => 'Kegiatan Mendatang',
        'starts_at' => now()->addDays(3),
        'ends_at' => now()->addDays(3)->addHours(2),
        'registration_closes_at' => now()->addDays(2),
    ]);
    dashboardEvent($organizer, 'finished', [
        'title' => 'Kegiatan Kemarin',
        'starts_at' => now()->subDays(2),
        'ends_at' => now()->subDays(2)->addHours(2),
        'registration_closes_at' => now()->subDays(3),
    ]);
    dashboardEvent($organizer, 'ongoing', ['title' => 'Kegiatan Berjalan']);

    $this->actingAs($organizer)
        ->get(route('manage.events.index'))
        ->assertOk()
        ->assertSeeInOrder(['Kegiatan Berjalan', 'Kegiatan Mendatang', 'Kegiatan Kemarin', 'Kegiatan Lama']);
});

it('shows 15 events per page', function () {
    $organizer = User::factory()->organizer()->create();
    Event::factory()->count(16)->for($organizer, 'organizer')->create();

    $content = $this->actingAs($organizer)->get(route('manage.events.index'))->assertOk()->getContent();

    expect(substr_count($content, 'class="eh-table-title"'))->toBe(15);
});

it('shows an empty state when the organizer has no events', function () {
    $this->actingAs(User::factory()->organizer()->create())
        ->get(route('manage.events.index'))
        ->assertOk()
        ->assertSee('Belum ada kegiatan')
        ->assertSee('Kegiatan yang Anda buat akan tampil di sini.')
        ->assertDontSee('Tidak ada kegiatan yang cocok')
        ->assertDontSee('<table', false);
});

it('shows an empty state when no event matches the filters', function () {
    $organizer = User::factory()->organizer()->create();
    dashboardEvent($organizer, 'upcoming', ['title' => 'Seminar Data Science']);

    $this->actingAs($organizer)
        ->get(route('manage.events.index', ['search' => 'robotika']))
        ->assertOk()
        ->assertSee('Tidak ada kegiatan yang cocok')
        ->assertSee('Coba kata kunci lain atau hapus sebagian filter.')
        ->assertDontSee('Belum ada kegiatan')
        ->assertDontSee('<table', false);
});

it('names the event list in the navbar after the role', function (string $state, ?string $label) {
    $response = $this->actingAs(User::factory()->{$state}()->create())->get(route('home'))->assertOk();

    if ($label !== null) {
        $response->assertSee('href="'.route('manage.events.index').'">'.$label.'</a>', false);
    }

    foreach (array_diff(['Kegiatan yang dikelola', 'Semua kegiatan'], [$label]) as $other) {
        $response->assertDontSee($other);
    }
})->with([
    'organizer' => ['organizer', 'Kegiatan yang dikelola'],
    'admin' => ['admin', 'Semua kegiatan'],
    'participant' => ['staff', null],
]);

it('lists the admin menu as Profil, Semua kegiatan, Kelola akun', function () {
    $this->actingAs(User::factory()->admin()->create())
        ->get(route('home'))
        ->assertOk()
        ->assertSeeInOrder(['>Profil</a>', '>Semua kegiatan</a>', '>Kelola akun</a>'], false);
});

it('keeps the organizer view without the admin filters and columns', function () {
    $organizer = User::factory()->organizer()->create();
    dashboardEvent($organizer, 'finished', ['title' => 'Pameran Foto Kampus']);

    $response = $this->actingAs($organizer)
        ->get(route('manage.events.index', ['organizer' => 999999, 'category' => 'unknown']))
        ->assertOk()
        ->assertSessionHasNoErrors()
        ->assertSee('Pameran Foto Kampus')
        ->assertSee('<th scope="col" class="eh-num eh-col-fit">Tanpa pendaftaran</th>', false)
        ->assertDontSee('name="organizer"', false)
        ->assertDontSee('name="category"', false)
        ->assertDontSee('<th scope="col">Penyelenggara</th>', false);

    expect(array_keys(dashboardSummary($response)))->toBe(['Total kegiatan', 'Total pendaftar', 'Total hadir', 'Rata-rata rating']);
});

// Semua kegiatan (admin)

it('shows events from every organizer to admins', function () {
    $this->travelTo('2026-12-06 10:00:00');
    dashboardEvent(User::factory()->organizer()->create(['name' => 'UKM Fotografi']), 'upcoming', ['title' => 'Pameran Foto Kampus']);
    dashboardEvent(User::factory()->organizer()->create(['name' => 'Pusat Karier']), 'upcoming', ['title' => 'Seminar Karier Digital']);

    $response = $this->actingAs(User::factory()->admin()->create())
        ->get(route('manage.events.index'))
        ->assertOk()
        ->assertSee('<title>Semua kegiatan - Event Hub</title>', false)
        ->assertSee('Rekap dan pengelolaan semua kegiatan di Event Hub.')
        ->assertDontSee('Akun penyelenggara:')
        ->assertSee('Pameran Foto Kampus')
        ->assertSee('Seminar Karier Digital')
        ->assertSeeInOrder(['<th scope="col">Kegiatan</th>', '<th scope="col">Penyelenggara</th>', '<th scope="col" class="eh-col-fit">Waktu</th>'], false)
        ->assertDontSee('Tanpa pendaftaran')
        ->assertSee('<td data-label="Penyelenggara">UKM Fotografi</td>', false)
        ->assertSee('<td data-label="Penyelenggara">Pusat Karier</td>', false);

    expect(substr_count($response->getContent(), 'class="eh-table-title"'))->toBe(2);
});

it('lists the filters for admins in order, with organizers who own an event', function () {
    User::factory()->organizer()->create(['name' => 'Organisasi Tanpa Kegiatan']);
    dashboardEvent(User::factory()->organizer()->create(['name' => 'UKM Fotografi']), 'upcoming');
    dashboardEvent(User::factory()->organizer()->create(['name' => 'Pusat Karier']), 'upcoming');

    $this->actingAs(User::factory()->admin()->create())
        ->get(route('manage.events.index'))
        ->assertOk()
        ->assertSeeInOrder(['for="search"', 'for="organizer"', 'for="category"', 'for="status"', 'Terapkan'], false)
        ->assertSeeInOrder(['<option value="">Semua penyelenggara</option>', '>Pusat Karier</option>', '>UKM Fotografi</option>'], false)
        ->assertSee('<option value="">Semua kategori</option>', false)
        ->assertDontSee('Organisasi Tanpa Kegiatan');
});

it('filters all events by organizer, category and status, alone and combined', function (array $query, array $expected) {
    $this->travelTo('2026-12-06 10:00:00');
    $fotografi = User::factory()->organizer()->create(['name' => 'UKM Fotografi']);
    $karier = User::factory()->organizer()->create(['name' => 'Pusat Karier']);

    dashboardEvent($fotografi, 'upcoming', ['title' => 'Kegiatan Alfa', 'category' => 'workshop']);
    dashboardEvent($fotografi, 'finished', ['title' => 'Kegiatan Bravo', 'category' => 'seminar']);
    dashboardEvent($karier, 'upcoming', ['title' => 'Kegiatan Charlie', 'category' => 'seminar']);
    dashboardEvent($karier, 'cancelled', ['title' => 'Kegiatan Delta', 'category' => 'workshop']);

    $ids = ['fotografi' => $fotografi->id, 'karier' => $karier->id];
    $query = array_map(fn (string $value) => $ids[$value] ?? $value, $query);

    $response = $this->actingAs(User::factory()->admin()->create())
        ->get(route('manage.events.index', $query))
        ->assertOk()
        ->assertSee(count($query).' aktif');

    foreach (['Kegiatan Alfa', 'Kegiatan Bravo', 'Kegiatan Charlie', 'Kegiatan Delta'] as $title) {
        in_array($title, $expected, true) ? $response->assertSee($title) : $response->assertDontSee($title);
    }
})->with([
    'organizer' => [['organizer' => 'fotografi'], ['Kegiatan Alfa', 'Kegiatan Bravo']],
    'category' => [['category' => 'seminar'], ['Kegiatan Bravo', 'Kegiatan Charlie']],
    'status' => [['status' => 'upcoming'], ['Kegiatan Alfa', 'Kegiatan Charlie']],
    'organizer and category' => [['organizer' => 'karier', 'category' => 'workshop'], ['Kegiatan Delta']],
    'category and status' => [['category' => 'seminar', 'status' => 'finished'], ['Kegiatan Bravo']],
    'all three' => [['organizer' => 'karier', 'category' => 'seminar', 'status' => 'upcoming'], ['Kegiatan Charlie']],
    'no match' => [['organizer' => 'fotografi', 'status' => 'cancelled'], []],
]);

it('keeps the chosen admin filters selected', function () {
    $organizer = User::factory()->organizer()->create(['name' => 'UKM Fotografi']);
    dashboardEvent($organizer, 'upcoming', ['category' => 'workshop']);

    $this->actingAs(User::factory()->admin()->create())
        ->get(route('manage.events.index', ['organizer' => $organizer->id, 'category' => 'workshop']))
        ->assertOk()
        ->assertSee('<option value="'.$organizer->id.'" selected>UKM Fotografi</option>', false)
        ->assertSee('<option value="workshop" selected>Workshop</option>', false);
});

it('rejects unknown admin filter values', function (array $query, string $field) {
    $this->actingAs(User::factory()->admin()->create())
        ->from(route('manage.events.index'))
        ->get(route('manage.events.index', $query))
        ->assertRedirect(route('manage.events.index'))
        ->assertSessionHasErrors($field);
})->with([
    'unknown organizer id' => [['organizer' => 999999], 'organizer'],
    'organizer that is not a number' => [['organizer' => 'abc'], 'organizer'],
    'unknown category' => [['category' => 'concert'], 'category'],
]);

it('names the admin filter fields in Indonesian', function () {
    $this->actingAs(User::factory()->admin()->create())
        ->from(route('manage.events.index'))
        ->get(route('manage.events.index', ['organizer' => 999999, 'category' => 'concert']))
        ->assertSessionHasErrors([
            'organizer' => 'Penyelenggara yang dipilih tidak valid.',
            'category' => 'Kategori yang dipilih tidak valid.',
        ]);
});

it('sums the figures of all events for admins, with Akan datang', function () {
    $this->travelTo('2026-12-06 10:00:00');
    $first = User::factory()->organizer()->create();
    $second = User::factory()->organizer()->create();

    $finished = dashboardEvent($first, 'finished');
    $registration = Registration::factory()->for($finished)->attended($finished->starts_at)->create();
    Review::factory()->for($registration->findAttendance())->create(['rating' => 5]);
    Registration::factory()->for($finished)->create(['status' => 'waitlisted']);
    Attendance::factory()->walkIn()->for($finished)->create();

    $other = dashboardEvent($second, 'finished');
    $otherRegistration = Registration::factory()->for($other)->attended($other->starts_at)->create();
    Review::factory()->for($otherRegistration->findAttendance())->create(['rating' => 4]);
    Attendance::factory()->walkIn()->count(2)->for($other)->create();

    Registration::factory()->for(dashboardEvent($first, 'upcoming'))->create();
    dashboardEvent($second, 'upcoming');
    dashboardEvent($second, 'ongoing');
    dashboardEvent($second, 'cancelled');

    $response = $this->actingAs(User::factory()->admin()->create())->get(route('manage.events.index'))->assertOk();

    expect(dashboardSummary($response))->toBe([
        'Total kegiatan' => '6',
        'Akan datang' => '2',
        'Total pendaftar' => '3',
        'Total hadir' => '5',
        'Rata-rata rating' => '4,5 / 5',
    ]);
});

it('shows registered and walk-in attendance as one Hadir total for admins', function () {
    $finished = dashboardEvent(User::factory()->organizer()->create(), 'finished');
    Registration::factory()->count(2)->for($finished)->attended($finished->starts_at)->create();
    Registration::factory()->for($finished)->create();
    Attendance::factory()->walkIn()->count(3)->for($finished)->create();

    $response = $this->actingAs(User::factory()->admin()->create())->get(route('manage.events.index'))->assertOk();

    expect(dashboardFirstRow($response))->toMatchArray(['Hadir' => '5'])
        ->not->toHaveKey('Tanpa pendaftaran');
});

it('shows a dash for Hadir before an event starts for admins', function () {
    dashboardEvent(User::factory()->organizer()->create(), 'upcoming');

    $response = $this->actingAs(User::factory()->admin()->create())->get(route('manage.events.index'))->assertOk();

    expect(dashboardFirstRow($response)['Hadir'])->toBe('–Tidak ada data');
});

it('shows the admin empty state when there are no events', function () {
    $this->actingAs(User::factory()->admin()->create())
        ->get(route('manage.events.index'))
        ->assertOk()
        ->assertSee('Belum ada kegiatan')
        ->assertSee('Kegiatan yang dibuat penyelenggara akan tampil di sini.')
        ->assertDontSee('Kegiatan yang Anda buat akan tampil di sini.');
});

it('loads the admin list without lazy loading', function () {
    foreach (range(1, 3) as $i) {
        $finished = dashboardEvent(User::factory()->organizer()->create(), 'finished');
        Registration::factory()->for($finished)->attended($finished->starts_at)->create();
    }

    expect(Model::preventsLazyLoading())->toBeTrue();

    $this->actingAs(User::factory()->admin()->create())
        ->get(route('manage.events.index'))
        ->assertOk();
});

it('shows the wide-screen clear-filters link only when a filter is active', function (string $state, array $query, bool $shown) {
    $user = User::factory()->{$state}()->create();
    dashboardEvent($state === 'organizer' ? $user : User::factory()->organizer()->create(), 'upcoming');

    $link = '<a class="btn btn-link d-none d-sm-inline-block" href="'.route('manage.events.index').'">Hapus filter</a>';
    $response = $this->actingAs($user)->get(route('manage.events.index', $query))->assertOk();

    $shown ? $response->assertSee($link, false) : $response->assertDontSee($link, false);
})->with([
    'organizer without filters' => ['organizer', [], false],
    'organizer with a search' => ['organizer', ['search' => 'Seminar'], true],
    'organizer with a status' => ['organizer', ['status' => 'upcoming'], true],
    'admin without filters' => ['admin', [], false],
    'admin with a category' => ['admin', ['category' => 'seminar'], true],
]);

it('fits the short columns to their content and leaves the names flexible', function (string $role) {
    $user = User::factory()->{$role}()->create();
    dashboardEvent($role === 'admin' ? User::factory()->organizer()->create() : $user, 'upcoming');

    $html = $this->actingAs($user)->get(route('manage.events.index'))->assertOk()->getContent();

    preg_match('/<thead>(.*?)<\/thead>/s', $html, $head);
    preg_match('/<tbody>(.*?)<\/tr>/s', $html, $row);
    preg_match_all('/<th scope="col"([^>]*)>([^<]+)<\/th>/', $head[1], $headers);
    preg_match_all('/<td([^>]*)>/', $row[1], $cells);

    $fits = fn (array $attributes): array => array_map(fn (string $value): bool => str_contains($value, 'eh-col-fit'), $attributes);
    $expected = array_map(fn (string $label): bool => ! in_array($label, ['Kegiatan', 'Penyelenggara'], true), $headers[2]);

    expect($headers[2])->toContain('Kegiatan', 'Waktu', 'Aksi')
        ->and(in_array('Penyelenggara', $headers[2], true))->toBe($role === 'admin')
        ->and($fits($headers[1]))->toBe($expected)
        ->and($fits($cells[1]))->toBe($expected);
})->with(['organizer', 'admin']);
