<?php

use App\Models\Event;
use App\Models\Registration;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;

beforeEach(function () {
    $this->travelTo(Carbon::parse('2026-12-06 10:00:00'));
});

/**
 * Read the card titles of Beranda in their order.
 *
 * @return array<int, string>
 */
function homeTitles(TestResponse $response): array
{
    preg_match_all('/class="stretched-link" href="[^"]*">(.*?)<\/a>/s', $response->getContent(), $matches);

    return array_map(fn (string $title) => html_entity_decode($title), $matches[1]);
}

/**
 * Create an event that starts the given number of days from now.
 */
function homeEvent(string $title, int $daysFromNow = 3, array $attributes = []): Event
{
    $startsAt = now()->addDays($daysFromNow)->setTime(13, 0);

    return Event::factory()->create([
        'title' => $title,
        'starts_at' => $startsAt,
        'ends_at' => $startsAt->copy()->addHours(3),
        'registration_closes_at' => $startsAt->copy()->subDay(),
        ...$attributes,
    ]);
}

it('lists only upcoming events by default and never cancelled ones', function () {
    homeEvent('Seminar Akan Datang');
    homeEvent('Workshop Berlangsung', 0, ['starts_at' => now()->subHour(), 'ends_at' => now()->addHour()]);
    homeEvent('Lomba Selesai', -3);
    homeEvent('Kegiatan Dibatalkan', 4, ['cancelled_at' => now()->subDay()]);

    $response = $this->get(route('home'))->assertOk()->assertViewIs('home');

    expect(homeTitles($response))->toBe(['Seminar Akan Datang']);
    $response->assertSee('Menampilkan 1–1 dari 1 kegiatan');
});

it('filters by time', function (string $time, string $title) {
    homeEvent('Seminar Akan Datang');
    homeEvent('Workshop Berlangsung', 0, ['starts_at' => now()->subHour(), 'ends_at' => now()->addHour()]);
    homeEvent('Lomba Selesai', -3);
    homeEvent('Kegiatan Dibatalkan', -4, ['cancelled_at' => now()->subDays(6)]);

    expect(homeTitles($this->get(route('home', ['time' => $time]))))->toBe([$title]);
})->with([
    ['upcoming', 'Seminar Akan Datang'],
    ['ongoing', 'Workshop Berlangsung'],
    ['finished', 'Lomba Selesai'],
]);

it('filters by category, format and audience', function (string $field, string $match, string $other) {
    homeEvent('Cocok', 3, [$field => $match]);
    homeEvent('Tidak cocok', 4, [$field => $other]);

    expect(homeTitles($this->get(route('home', [$field => $match]))))->toBe(['Cocok']);
})->with([
    'category' => ['category', 'workshop', 'seminar'],
    'format' => ['format', 'online', 'offline'],
    'audience' => ['audience', 'students', 'public'],
]);

it('searches the title, the description and the organizer name', function () {
    // Fixed names, because the organizer factory may also pick "Pusat Karier".
    $career = User::factory()->organizer()->create(['name' => 'Pusat Karier']);
    $other = User::factory()->organizer()->create(['name' => 'Badan Eksekutif Mahasiswa']);
    homeEvent('Kelas Git untuk Pemula', 3, ['organizer_id' => $other->id, 'description' => 'Belajar dasar.']);
    homeEvent('Talkshow Wirausaha', 4, ['organizer_id' => $other->id, 'description' => 'Belajar git bersama alumni.']);
    homeEvent('Seminar Karier', 5, ['organizer_id' => $career->id, 'description' => 'Persiapan kerja.']);
    homeEvent('Donor Darah', 6, ['organizer_id' => $other->id, 'description' => 'Kegiatan sosial.']);

    expect(homeTitles($this->get(route('home', ['search' => 'git']))))->toBe(['Kelas Git untuk Pemula', 'Talkshow Wirausaha'])
        ->and(homeTitles($this->get(route('home', ['search' => 'Pusat Karier']))))->toBe(['Seminar Karier']);
});

it('keeps the search inside one group so filters still apply', function () {
    homeEvent('Workshop Git', 3, ['category' => 'workshop', 'description' => 'Praktik.']);
    homeEvent('Seminar Lain', 4, ['category' => 'seminar', 'description' => 'Membahas git.']);
    homeEvent('Seminar Git Selesai', -3, ['category' => 'workshop']);

    expect(homeTitles($this->get(route('home', ['search' => 'git', 'category' => 'workshop']))))->toBe(['Workshop Git']);
});

it('sorts upcoming events', function (string $sort, array $titles) {
    homeEvent('Lusa', 2, ['created_at' => now()->subDays(1)]);
    homeEvent('Minggu depan', 7, ['created_at' => now()->subDays(3)]);
    homeEvent('Bulan depan', 30, ['created_at' => now()->subDays(2)]);

    expect(homeTitles($this->get(route('home', ['sort' => $sort]))))->toBe($titles);
})->with([
    'nearest' => ['nearest', ['Lusa', 'Minggu depan', 'Bulan depan']],
    'farthest' => ['farthest', ['Bulan depan', 'Minggu depan', 'Lusa']],
    'newest' => ['newest', ['Lusa', 'Bulan depan', 'Minggu depan']],
]);

it('sorts finished events from today outward', function (string $sort, array $titles) {
    homeEvent('Kemarin lusa', -2);
    homeEvent('Minggu lalu', -7);
    homeEvent('Bulan lalu', -30);

    expect(homeTitles($this->get(route('home', ['time' => 'finished', 'sort' => $sort]))))->toBe($titles);
})->with([
    'nearest' => ['nearest', ['Kemarin lusa', 'Minggu lalu', 'Bulan lalu']],
    'farthest' => ['farthest', ['Bulan lalu', 'Minggu lalu', 'Kemarin lusa']],
]);

it('shows 12 events per page and keeps the query string on page 2', function () {
    foreach (range(1, 14) as $day) {
        homeEvent('Workshop hari '.$day, $day, ['category' => 'workshop']);
    }

    $first = $this->get(route('home', ['category' => 'workshop']));

    expect(homeTitles($first))->toHaveCount(12);
    $first->assertSee('Menampilkan 1–12 dari 14 kegiatan')
        ->assertSee(e(route('home', ['category' => 'workshop', 'page' => 2])), false);

    $second = $this->get(route('home', ['category' => 'workshop', 'page' => 2]));

    expect(homeTitles($second))->toBe(['Workshop hari 13', 'Workshop hari 14']);
    $second->assertSee('Menampilkan 13–14 dari 14 kegiatan');
});

it('rejects invalid filter values', function (string $field, mixed $value) {
    $this->from(route('home'))
        ->get(route('home', [$field => $value]))
        ->assertRedirect(route('home'))
        ->assertSessionHasErrors($field);
})->with([
    ['category', 'konser'],
    ['format', 'tatap-muka'],
    ['time', 'cancelled'],
    ['audience', 'alumni'],
    ['sort', 'title'],
    ['search', str_repeat('a', 101)],
]);

it('names the fields in indonesian in error messages', function () {
    $this->from(route('home'))
        ->get(route('home', ['audience' => 'alumni']))
        ->assertSessionHasErrors(['audience' => 'Terbuka untuk yang dipilih tidak valid.']);
});

it('counts the active filters but not the search', function () {
    homeEvent('Seminar', 3, ['category' => 'seminar', 'format' => 'online', 'audience' => 'public']);

    $this->get(route('home'))->assertDontSee('aktif</span>', false)->assertDontSee('<details class="eh-filter" open', false);
    $this->get(route('home', ['search' => 'Seminar']))->assertDontSee('aktif</span>', false);
    $this->get(route('home', ['time' => 'upcoming', 'sort' => 'nearest']))->assertDontSee('aktif</span>', false);
    $this->get(route('home', ['category' => 'seminar', 'format' => 'online', 'audience' => 'public', 'sort' => 'farthest']))
        ->assertSee('4 aktif')
        ->assertSee('<details class="eh-filter"  open', false);
});

it('shows the keyword in the subtitle', function () {
    homeEvent('Kelas Git untuk Pemula');

    $this->get(route('home'))->assertSee('Temukan seminar, workshop, kompetisi, dan kegiatan lain di Dummy University.');
    $this->get(route('home', ['search' => 'Git <b>']))->assertSee('Hasil pencarian untuk “Git &lt;b&gt;”.', false);
});

it('shows the empty state when no event is coming', function () {
    homeEvent('Lomba Selesai', -3);

    $this->get(route('home'))
        ->assertSee('Belum ada kegiatan yang akan datang')
        ->assertSee('Kegiatan baru akan tampil di sini.')
        ->assertDontSee('Tidak ada kegiatan yang cocok');
});

it('shows the no-match state for a search or a filter', function (array $query) {
    homeEvent('Seminar Karier', 3, ['category' => 'seminar']);

    $this->get(route('home', $query))
        ->assertSee('Tidak ada kegiatan yang cocok')
        ->assertSee('Coba kata kunci lain atau hapus sebagian filter.')
        ->assertDontSee('Belum ada kegiatan yang akan datang');
})->with([
    'search' => [['search' => 'robotik']],
    'filter' => [['category' => 'workshop']],
]);

it('fills the navbar search with the keyword on Beranda only', function () {
    $this->get(route('home', ['search' => 'robotik']))
        ->assertSee('id="navbar-search" class="form-control" type="search" name="search" maxlength="100"', false)
        ->assertSee('placeholder="Cari kegiatan" value="robotik"', false);

    $this->get(route('login', ['search' => 'robotik']))
        ->assertSee('placeholder="Cari kegiatan" value=""', false);
});

it('shows the seat text of upcoming events', function (int $quota, int $registered, int $waitlisted, string $html) {
    $event = homeEvent('Seminar', 3, ['quota' => $quota]);
    Registration::factory()->count($registered)->for($event)->create();
    Registration::factory()->count($waitlisted)->for($event)->create(['status' => 'waitlisted']);

    $this->get(route('home'))->assertSee($html, false);
})->with([
    'available' => [20, 4, 0, '<span class="eh-seats eh-seats-available">16 kursi tersisa</span>'],
    'few left' => [8, 3, 0, '<span class="eh-seats eh-seats-low">5 kursi tersisa</span>'],
    'full' => [2, 2, 0, '<span class="eh-seats eh-seats-full">Penuh</span>'],
    'full with a waitlist' => [2, 2, 3, '<span class="eh-seats eh-seats-full">Penuh, antrean 3</span>'],
]);

it('shows registration closed in a muted tone', function () {
    homeEvent('Seminar', 3, ['registration_closes_at' => now()->subHour()]);

    $this->get(route('home'))->assertSee('<span class="eh-seats text-body-secondary">Pendaftaran ditutup</span>', false);
});

it('shows the status label only once an event has started, without seat text', function () {
    homeEvent('Seminar Akan Datang', 3);
    homeEvent('Workshop Berlangsung', 0, ['starts_at' => now()->subHour(), 'ends_at' => now()->addHour()]);
    homeEvent('Lomba Selesai', -3);

    $this->get(route('home'))->assertDontSee('eh-status ', false);
    $this->get(route('home', ['time' => 'ongoing']))
        ->assertSee('<span class="eh-status eh-status-warning">Berlangsung</span>', false)
        ->assertDontSee('eh-seats', false);
    $this->get(route('home', ['time' => 'finished']))
        ->assertSee('<span class="eh-status eh-status-neutral">Selesai</span>', false)
        ->assertDontSee('eh-seats', false);
});

it('shows the card facts and links to the detail page', function () {
    $event = homeEvent('Kelas Git untuk Pemula', 10, ['format' => 'online', 'location' => null, 'category' => 'workshop']);

    $this->get(route('home'))
        ->assertSee(route('events.show', $event))
        ->assertSee('<span class="eh-label-category">Workshop</span>', false)
        ->assertSee('<span class="eh-date-block-month">Des</span>', false)
        ->assertSee('<span class="eh-date-block-day">16</span>', false)
        ->assertSee('<time datetime="2026-12-16T13:00:00+07:00">16 Des 2026</time>', false)
        ->assertSee('13.00–16.00 WIB')
        ->assertSee('Online');
});

it('marks the parts of the card that change on phones', function () {
    homeEvent('Kelas Git untuk Pemula', 10);

    $this->get(route('home'))
        ->assertSee('16 Des 2026</time><span class="eh-event-time-compact"> 13.00–16.00 WIB</span>', false)
        ->assertSee('<li class="eh-event-fact-time">', false)
        ->assertSee('<span class="eh-event-organizer">', false)
        ->assertSee('<div class="eh-event-labels">', false);
});

it('shows the default poster when none was uploaded, and the uploaded one otherwise', function () {
    homeEvent('Tanpa Poster', 3);
    homeEvent('Dengan Poster', 4, ['poster' => 'posters/abc.jpg']);

    $this->get(route('home'))
        ->assertSee('src="'.asset('images/poster-default.svg').'" alt=""', false)
        ->assertSee('src="'.Storage::disk('public')->url('posters/abc.jpg').'" alt="Poster Dengan Poster"', false);
});

it('does not load the description for the cards', function () {
    homeEvent('Seminar', 3, ['description' => 'Deskripsi kegiatan.']);

    $event = $this->get(route('home'))->viewData('events')->first();

    expect($event->getAttributes())->not->toHaveKey('description')
        ->and($event->registered_count)->toBe(0)
        ->and($event->relationLoaded('organizer'))->toBeTrue();
});

it('shows the wide-screen clear-filters link only when a keyword or filter is active', function (array $query, bool $shown) {
    homeEvent('Seminar Karier');

    $link = '<a class="btn btn-link d-none d-sm-inline-block" href="'.route('home').'">Hapus filter</a>';
    $response = $this->get(route('home', $query))->assertOk();

    $shown ? $response->assertSee($link, false) : $response->assertDontSee($link, false);
})->with([
    'no filters' => [[], false],
    'default time and sort' => [['time' => 'upcoming', 'sort' => 'nearest'], false],
    'keyword only' => [['search' => 'Seminar'], true],
    'filter' => [['category' => 'seminar'], true],
]);
