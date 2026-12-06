<?php

use App\Models\Event;
use App\Models\Registration;
use App\Models\Review;
use App\Models\User;
use App\Models\WalkInAttendee;
use Illuminate\Testing\TestResponse;

/**
 * Read the summary figures of a page as label => value.
 *
 * @return array<string, string>
 */
function dashboardSummary(TestResponse $response): array
{
    preg_match_all('/eh-summary-label">(.*?)<\/div>\s*<div class="eh-summary-value">(.*?)<\/div>/s', $response->getContent(), $matches);

    return array_combine($matches[1], array_map('trim', $matches[2]));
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

it('forbids participants and admins', function (string $state) {
    $this->actingAs(User::factory()->{$state}()->create())
        ->get(route('manage.events.index'))
        ->assertForbidden();
})->with(['staff', 'admin']);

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
        $registration = Registration::factory()->for($finished)->create(['attended_at' => $finished->starts_at]);
        Review::factory()->for($registration)->create(['rating' => $rating]);
    }
    Registration::factory()->for($finished)->create();
    Registration::factory()->for($finished)->create(['status' => 'waitlisted']);
    WalkInAttendee::factory()->count(2)->for($finished)->create();

    Registration::factory()->for(dashboardEvent($organizer, 'upcoming'))->create();

    $other = dashboardEvent(User::factory()->organizer()->create(), 'finished');
    $otherRegistration = Registration::factory()->for($other)->create(['attended_at' => $other->starts_at]);
    Review::factory()->for($otherRegistration)->create(['rating' => 1]);
    WalkInAttendee::factory()->for($other)->create();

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

    expect(dashboardSummary($response)['Rata-rata rating'])->toBe('–');
});

it('shows the figures of a finished event', function () {
    $organizer = User::factory()->organizer()->create();
    $event = dashboardEvent($organizer, 'finished', ['quota' => 30]);

    $attended = Registration::factory()->for($event)->create(['attended_at' => $event->starts_at]);
    Review::factory()->for($attended)->create(['rating' => 4]);
    Registration::factory()->for($event)->create();
    Registration::factory()->count(3)->for($event)->create(['status' => 'waitlisted']);
    WalkInAttendee::factory()->count(2)->for($event)->create();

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
    WalkInAttendee::factory()->for($event)->create();

    $response = $this->actingAs($organizer)->get(route('manage.events.index'))->assertOk();

    expect(dashboardFirstRow($response))->toMatchArray([
        'Status' => $label,
        'Pendaftar' => '2 / 30',
        'Antrean' => '1',
        'Hadir' => '–',
        'Tanpa pendaftaran' => '–',
        'Rating' => '–',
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

it('shows Kegiatan yang dikelola in the navbar only to organizers', function (string $state, bool $visible) {
    $response = $this->actingAs(User::factory()->{$state}()->create())->get(route('home'))->assertOk();

    $visible
        ? $response->assertSee('Kegiatan yang dikelola')
        : $response->assertDontSee('Kegiatan yang dikelola');
})->with([
    'organizer' => ['organizer', true],
    'participant' => ['staff', false],
    'admin' => ['admin', false],
]);
