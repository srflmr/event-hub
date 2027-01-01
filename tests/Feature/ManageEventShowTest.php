<?php

use App\Models\Attendance;
use App\Models\Event;
use App\Models\Registration;
use App\Models\Review;
use App\Models\User;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;

/**
 * Read the summary figures of the page as label => value.
 *
 * @return array<string, string>
 */
function showSummary(TestResponse $response): array
{
    preg_match_all('/eh-summary-label">(.*?)<\/div>\s*<div class="eh-summary-value">(.*?)<\/div>/s', $response->getContent(), $matches);

    return array_combine($matches[1], array_map(fn (string $value): string => trim(strip_tags($value)), $matches[2]));
}

/**
 * Read the detail rows of the page as term => text.
 *
 * @return array<string, string>
 */
function showDetails(TestResponse $response): array
{
    preg_match_all('/<dt>(.*?)<\/dt>\s*<dd>(.*?)<\/dd>/s', $response->getContent(), $matches);

    return array_combine($matches[1], array_map(fn (string $value) => trim(preg_replace('/\s+/', ' ', strip_tags($value))), $matches[2]));
}

/**
 * Create a one-day event on 16 December 2026 for the organizer.
 */
function showEvent(User $organizer, array $attributes = []): Event
{
    return Event::factory()->for($organizer, 'organizer')->create([
        'title' => 'Seminar Karier Digital',
        'category' => 'seminar',
        'format' => 'offline',
        'location' => 'Auditorium Utama',
        'online_url' => null,
        'audience' => 'campus',
        'starts_at' => '2026-12-16 13:00:00',
        'ends_at' => '2026-12-16 16:00:00',
        'registration_closes_at' => '2026-12-15 23:59:00',
        'quota' => 30,
        'contact_name' => 'Rina Kusuma',
        'contact_phone' => '+6281322221111',
        'review_period_days' => 7,
        ...$attributes,
    ]);
}

it('redirects guests to the login page', function () {
    $event = showEvent(User::factory()->organizer()->create());

    $this->get(route('manage.events.show', $event))->assertRedirect(route('login'));
});

it('forbids participants and other organizers', function (string $state) {
    $event = showEvent(User::factory()->organizer()->create());

    $this->actingAs(User::factory()->{$state}()->create())
        ->get(route('manage.events.show', $event))
        ->assertForbidden();
})->with(['staff', 'organizer']);

it('opens for the event organizer with a breadcrumb', function () {
    $organizer = User::factory()->organizer()->create();
    $event = showEvent($organizer);

    $this->actingAs($organizer)
        ->get(route('manage.events.show', $event))
        ->assertOk()
        ->assertViewIs('manage.events.show')
        ->assertSee('Seminar Karier Digital - Kelola kegiatan - Event Hub')
        ->assertSee('aria-label="Jejak halaman"', false)
        ->assertSee('<a href="'.route('manage.events.index').'">Kegiatan yang dikelola</a>', false);
});

it('opens for an admin with Semua kegiatan in the breadcrumb', function () {
    $event = showEvent(User::factory()->organizer()->create());

    $this->actingAs(User::factory()->admin()->create())
        ->get(route('manage.events.show', $event))
        ->assertOk()
        ->assertSee('aria-label="Jejak halaman"', false)
        ->assertSee('<a href="'.route('manage.events.index').'">Semua kegiatan</a>', false)
        ->assertDontSee('Kegiatan yang dikelola');
});

it('shows the labels, schedule, location and organizer in the header', function () {
    $this->travelTo('2026-12-06 10:00:00');
    $organizer = User::factory()->organizer()->create(['name' => 'Pusat Karier']);
    $event = showEvent($organizer);

    $this->actingAs($organizer)
        ->get(route('manage.events.show', $event))
        ->assertOk()
        ->assertSee('<span class="eh-label-category">Seminar</span>', false)
        ->assertSee('Akan datang')
        ->assertSee('<h1 class="h2 mb-2">Seminar Karier Digital</h1>', false)
        ->assertSee('<time datetime="2026-12-16T13:00:00+07:00">Rabu, 16 Desember 2026 13.00–16.00 WIB</time>', false)
        ->assertSee('Auditorium Utama')
        ->assertSee('Pusat Karier')
        ->assertSee('Ringkasan');
});

it('shows Online as the location of an online event', function () {
    $organizer = User::factory()->organizer()->create();
    $event = showEvent($organizer, ['format' => 'online', 'location' => null, 'online_url' => 'https://meet.example.com/abc']);

    $this->actingAs($organizer)
        ->get(route('manage.events.show', $event))
        ->assertOk()
        ->assertSee('<i class="bi bi-geo-alt" aria-hidden="true"></i>Online', false);
});

it('shows the figures of an event that has started', function () {
    $this->travelTo('2026-12-20 10:00:00');
    $organizer = User::factory()->organizer()->create();
    $event = showEvent($organizer);

    foreach ([5, 4] as $rating) {
        $registration = Registration::factory()->for($event)->attended($event->starts_at)->create();
        Review::factory()->for($registration->findAttendance())->create(['rating' => $rating]);
    }
    Registration::factory()->for($event)->create();
    Registration::factory()->count(2)->for($event)->create(['status' => 'waitlisted']);
    Attendance::factory()->walkIn()->count(4)->for($event)->create();

    $response = $this->actingAs($organizer)->get(route('manage.events.show', $event))->assertOk();

    expect(showSummary($response))->toBe([
        'Pendaftar' => '3 / 30',
        'Antrean' => '2',
        'Hadir (terdaftar)' => '2',
        'Hadir (tanpa pendaftaran)' => '4',
        'Rata-rata rating' => '4,5 / 5',
    ]);
});

it('shows dashes for figures that are not meaningful yet', function (string $now, array $attributes) {
    $this->travelTo($now);
    $organizer = User::factory()->organizer()->create();
    $event = showEvent($organizer, $attributes);
    Registration::factory()->for($event)->create();
    Attendance::factory()->walkIn()->for($event)->create();

    $response = $this->actingAs($organizer)->get(route('manage.events.show', $event))->assertOk();

    expect(showSummary($response))->toBe([
        'Pendaftar' => '1 / 30',
        'Antrean' => '0',
        'Hadir (terdaftar)' => '–Tidak ada data',
        'Hadir (tanpa pendaftaran)' => '–Tidak ada data',
        'Rata-rata rating' => '–Tidak ada data',
    ]);
})->with([
    'upcoming' => ['2026-12-06 10:00:00', []],
    'cancelled' => ['2026-12-20 10:00:00', ['cancelled_at' => '2026-12-10 10:00:00']],
]);

it('shows a dash for the rating of a finished event without reviews', function () {
    $this->travelTo('2026-12-20 10:00:00');
    $organizer = User::factory()->organizer()->create();
    $event = showEvent($organizer);

    $response = $this->actingAs($organizer)->get(route('manage.events.show', $event))->assertOk();

    expect(showSummary($response)['Rata-rata rating'])->toBe('–Tidak ada data');
});

it('shows every detail row of an onsite event', function () {
    $organizer = User::factory()->organizer()->create();
    $event = showEvent($organizer);

    $response = $this->actingAs($organizer)
        ->get(route('manage.events.show', $event))
        ->assertOk()
        ->assertSee('<a href="tel:+6281322221111">0813-2222-1111</a>', false)
        ->assertSee('<time datetime="2026-12-15T23:59:00+07:00">', false)
        ->assertSee('<time datetime="2026-12-16T16:00:00+07:00">', false)
        ->assertSee('<time datetime="2026-12-23T23:59:59+07:00">', false);

    expect(showDetails($response))->toBe([
        'Kategori' => 'Seminar',
        'Bentuk kegiatan' => 'Onsite',
        'Terbuka untuk' => 'Warga kampus',
        'Batas pendaftaran' => 'Selasa, 15 Desember 2026 23.59 WIB',
        'Kontak panitia' => 'Rina Kusuma 0813-2222-1111',
        'Masa ulasan' => '7 hari',
        'Ulasan dibuka' => 'Rabu, 16 Desember 2026 16.00 WIB',
        'Ulasan ditutup' => 'Rabu, 23 Desember 2026 23.59 WIB',
    ]);
});

it('shows the online link only for online and hybrid events', function (string $format, ?string $location, bool $visible) {
    $organizer = User::factory()->organizer()->create();
    $url = $format === 'offline' ? null : 'https://meet.example.com/karier';
    $event = showEvent($organizer, ['format' => $format, 'location' => $location, 'online_url' => $url]);

    $response = $this->actingAs($organizer)->get(route('manage.events.show', $event))->assertOk();
    $details = showDetails($response);

    if ($visible) {
        expect($details['Tautan online'])->toBe('https://meet.example.com/karier');
        $response->assertSee('<a href="https://meet.example.com/karier" rel="noopener noreferrer" target="_blank" class="text-break">', false);
    } else {
        expect($details)->not->toHaveKey('Tautan online');
    }
})->with([
    'onsite' => ['offline', 'Auditorium Utama', false],
    'online' => ['online', null, true],
    'hybrid' => ['hybrid', 'Auditorium Utama', true],
]);

it('shows the description and the requirements with their line breaks, escaped', function () {
    $organizer = User::factory()->organizer()->create();
    $event = showEvent($organizer, [
        'description' => "Baris pertama\nBaris <b>kedua</b>",
        'requirements' => "Membawa laptop\nMengisi daftar hadir",
    ]);

    $this->actingAs($organizer)
        ->get(route('manage.events.show', $event))
        ->assertOk()
        ->assertSee('<h2 id="event-description-title" class="h5 mb-3">Deskripsi</h2>', false)
        ->assertSee('<p class="eh-text-lines eh-long-text-body mb-0">Baris pertama<br />'."\n".'Baris &lt;b&gt;kedua&lt;/b&gt;</p>', false)
        ->assertSee('<h3 class="h6 fw-semibold mt-3 mb-2">Syarat peserta</h3>', false)
        ->assertSee('<p class="eh-text-lines mb-0">Membawa laptop<br />'."\n".'Mengisi daftar hadir</p>', false);
});

it('leaves out Syarat peserta when the event has no requirements', function () {
    $organizer = User::factory()->organizer()->create();
    $event = showEvent($organizer, ['description' => 'Seminar tentang karier.', 'requirements' => null]);

    $this->actingAs($organizer)
        ->get(route('manage.events.show', $event))
        ->assertOk()
        ->assertSee('<p class="eh-text-lines eh-long-text-body mb-0">Seminar tentang karier.</p>', false)
        ->assertDontSee('Syarat peserta');
});

it('shows the poster of the event', function () {
    $organizer = User::factory()->organizer()->create();
    $event = showEvent($organizer, ['poster' => 'posters/seminar.jpg']);

    $this->actingAs($organizer)
        ->get(route('manage.events.show', $event))
        ->assertOk()
        ->assertSee('<h2 id="event-poster-title" class="h5 mb-3">Poster</h2>', false)
        ->assertSee('<img src="'.Storage::url('posters/seminar.jpg').'" alt="Poster Seminar Karier Digital" width="400" height="500"', false)
        ->assertDontSee('Kegiatan ini belum punya poster.');
});

it('says when the event has no poster', function () {
    $organizer = User::factory()->organizer()->create();
    $event = showEvent($organizer, ['poster' => null]);

    $this->actingAs($organizer)
        ->get(route('manage.events.show', $event))
        ->assertOk()
        ->assertSee('<p class="text-body-secondary mb-0">Kegiatan ini belum punya poster.</p>', false)
        ->assertDontSee('class="eh-poster-full"', false);
});

it('returns 404 for an unknown event', function () {
    $this->actingAs(User::factory()->organizer()->create())
        ->get(route('manage.events.show', 999999))
        ->assertNotFound();
});

it('links to the Pendaftar tab with the number of registrants', function () {
    $organizer = User::factory()->organizer()->create();
    $event = showEvent($organizer);
    Registration::factory()->count(2)->for($event)->create();

    $this->actingAs($organizer)
        ->get(route('manage.events.show', $event))
        ->assertSee('href="'.route('manage.events.registrations', $event).'">Pendaftar (2)</a>', false);
});

it('offers the sections in a select on phones, with the current one selected', function () {
    $organizer = User::factory()->organizer()->create();
    $event = showEvent($organizer);
    Registration::factory()->count(2)->for($event)->create();

    $this->actingAs($organizer)
        ->get(route('manage.events.registrations', $event))
        ->assertOk()
        ->assertSee('<form method="GET" action="'.route('manage.events.section', $event).'" class="d-md-none mb-4">', false)
        ->assertSee('<option value="registrations" selected>Pendaftar (2)</option>', false)
        ->assertSee('<option value="summary" >Ringkasan</option>', false)
        ->assertSee('<button type="submit" class="btn btn-primary">Buka</button>', false)
        ->assertDontSee('<noscript>', false);
});

it('opens the picked section', function (string $section, string $route) {
    $organizer = User::factory()->organizer()->create();
    $event = showEvent($organizer);

    $this->actingAs($organizer)
        ->get(route('manage.events.section', [$event, 'section' => $section]))
        ->assertRedirect(route($route, $event));
})->with([
    'summary' => ['summary', 'manage.events.show'],
    'registrations' => ['registrations', 'manage.events.registrations'],
    'attendance' => ['attendance', 'manage.events.attendance'],
    'late attendance' => ['late-attendance', 'manage.events.late-attendance'],
    'reviews' => ['reviews', 'manage.events.reviews'],
]);

it('rejects an unknown section', function () {
    $organizer = User::factory()->organizer()->create();
    $event = showEvent($organizer);

    $this->actingAs($organizer)
        ->from(route('manage.events.show', $event))
        ->get(route('manage.events.section', [$event, 'section' => 'payments']))
        ->assertRedirect(route('manage.events.show', $event))
        ->assertSessionHasErrors('section');
});

it('forbids opening a section of an event the user does not manage', function (string $state) {
    $event = showEvent(User::factory()->organizer()->create());

    $this->actingAs(User::factory()->{$state}()->create())
        ->get(route('manage.events.section', [$event, 'section' => 'summary']))
        ->assertForbidden();
})->with(['staff', 'organizer']);
