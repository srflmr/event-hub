<?php

use App\Models\Event;
use App\Models\Registration;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;

beforeEach(function () {
    $this->travelTo(Carbon::parse('2026-12-06 10:00:00'));
    $this->organizer = User::factory()->organizer()->create();
    $this->event = Event::factory()->for($this->organizer, 'organizer')->create(['title' => 'Seminar Karier']);
});

/**
 * Register a participant with the given name for the event.
 *
 * The email follows the name, because a random one could match a search for someone else.
 */
function registrant(Event $event, string $name, array $userAttributes = [], array $attributes = [], string $type = 'student'): Registration
{
    return Registration::factory()
        ->for($event)
        ->for(User::factory()->{$type}()->create(['name' => $name, 'email' => Str::slug($name, '.').'@example.com', ...$userAttributes]))
        ->create($attributes);
}

/**
 * Read the cells of every table row as text.
 *
 * @return list<list<string>>
 */
function registrantRows(TestResponse $response): array
{
    preg_match('/<tbody>(.*?)<\/tbody>/s', $response->getContent(), $body);
    preg_match_all('/<tr>(.*?)<\/tr>/s', $body[1] ?? '', $rows);

    return array_map(function (string $row) {
        preg_match_all('/<td[^>]*>(.*?)<\/td>/s', $row, $cells);

        return array_map(fn (string $cell) => trim(preg_replace('/\s+/', ' ', strip_tags($cell))), $cells[1]);
    }, $rows[1]);
}

it('shows the registrants to the event organizer and admins', function (string $actor) {
    registrant($this->event, 'Budi Santoso', ['email' => 'budi@student.dummyuniversity.ac.id', 'nim' => '2310511001'], ['created_at' => '2026-12-05 09:30:00']);
    registrant($this->event, 'Rina Wulandari', ['email' => 'rina@dummyuniversity.ac.id'], ['created_at' => '2026-12-04 14:00:00'], 'staff');
    registrant($this->event, 'Andi Pratama', ['email' => 'andi@example.com'], ['created_at' => '2026-12-05 09:30:00'], 'publicParticipant');

    $response = $this->actingAs($actor === 'admin' ? User::factory()->admin()->create() : $this->organizer)
        ->get(route('manage.events.registrations', $this->event))
        ->assertOk()
        ->assertViewIs('manage.registrations.index')
        ->assertSee('<title>Seminar Karier - Pendaftar - Kelola kegiatan - Event Hub</title>', false)
        ->assertSee('<h1 class="h2 mb-2">Seminar Karier</h1>', false)
        ->assertSee('id="'.($actor === 'admin' ? 'cancel-event-modal' : 'request-cancel-modal').'"', false)
        ->assertSee('Menampilkan 1–3 dari 3 pendaftar')
        ->assertSee('<time datetime="2026-12-04T14:00:00+07:00">', false);

    expect(registrantRows($response))->toBe([
        ['1', 'Rina Wulandari rina@dummyuniversity.ac.id', 'Dosen/Staf', 'Terdaftar', '4 Des 2026 14.00 WIB'],
        ['2', 'Budi Santoso budi@student.dummyuniversity.ac.id', '2310511001', 'Terdaftar', '5 Des 2026 09.30 WIB'],
        ['3', 'Andi Pratama andi@example.com', 'Umum', 'Terdaftar', '5 Des 2026 09.30 WIB'],
    ]);
})->with(['organizer', 'admin']);

it('forbids other organizers and participants', function (string $state) {
    $this->actingAs(User::factory()->{$state}()->create())
        ->get(route('manage.events.registrations', $this->event))
        ->assertForbidden();
})->with(['organizer', 'student']);

it('forbids a registered participant of the event', function () {
    $this->actingAs(registrant($this->event, 'Budi Santoso')->user)
        ->get(route('manage.events.registrations', $this->event))
        ->assertForbidden();
});

it('redirects guests to the login page', function () {
    $this->get(route('manage.events.registrations', $this->event))->assertRedirect(route('login'));
});

it('lists the registered participants of this event, then its waitlist with the place of each', function () {
    registrant($this->event, 'Siti Rahma', [], ['status' => 'waitlisted', 'created_at' => '2026-12-01 09:00:00']);
    registrant($this->event, 'Dewi Lestari', [], ['status' => 'waitlisted', 'created_at' => '2026-12-01 10:00:00']);
    registrant($this->event, 'Budi Santoso', [], ['created_at' => '2026-12-02 09:00:00']);
    $other = Event::factory()->for($this->organizer, 'organizer')->create();
    registrant($other, 'Agus Wijaya', [], ['status' => 'waitlisted']);

    $response = $this->actingAs($this->organizer)
        ->get(route('manage.events.registrations', $this->event))
        ->assertSee('Menampilkan 1–3 dari 3 pendaftar dan antrean')
        ->assertDontSee('Agus Wijaya');
    $rows = registrantRows($response);

    expect($rows)->toHaveCount(3)
        ->and($rows[0][1])->toStartWith('Budi Santoso')
        ->and($rows[1][1])->toStartWith('Siti Rahma')
        ->and(array_slice($rows[1], 3))->toBe(['Antrean nomor 1', '–Tidak ada data'])
        ->and($rows[2][1])->toStartWith('Dewi Lestari')
        ->and($rows[2][3])->toBe('Antrean nomor 2');

    // The place does not change when a search leaves out the people before.
    $search = $this->get(route('manage.events.registrations', [$this->event, 'search' => 'Dewi']));
    expect(registrantRows($search)[0][3])->toBe('Antrean nomor 2');
});

it('searches by name, email and NIM', function (string $search) {
    registrant($this->event, 'Budi Santoso', ['email' => 'bsantoso@student.dummyuniversity.ac.id', 'nim' => '2310511001']);
    registrant($this->event, 'Siti Rahma', ['email' => 'siti@student.dummyuniversity.ac.id', 'nim' => '2210512002']);

    $response = $this->actingAs($this->organizer)
        ->get(route('manage.events.registrations', [$this->event, 'search' => $search]))
        ->assertSee('value="'.$search.'"', false)
        ->assertSee('Menampilkan 1–1 dari 1 pendaftar')
        // The tab keeps the total, not the number of results.
        ->assertSee('Pendaftar (2)');

    expect(registrantRows($response))->toHaveCount(1)
        ->and(registrantRows($response)[0][1])->toStartWith('Budi Santoso');
})->with([
    'name' => ['budi'],
    'email' => ['bsantoso@student'],
    'NIM' => ['2310511'],
]);

it('does not find registrants of another event', function () {
    registrant($this->event, 'Budi Santoso', ['email' => 'budi@example.com']);
    registrant(Event::factory()->for($this->organizer, 'organizer')->create(), 'Agus Wijaya');

    $this->actingAs($this->organizer)
        ->get(route('manage.events.registrations', [$this->event, 'search' => 'Agus']))
        ->assertSee('Tidak ada pendaftar yang cocok')
        ->assertSee('Coba kata kunci lain.')
        ->assertSee('<a class="btn btn-outline-primary" href="'.route('manage.events.registrations', $this->event).'">Hapus filter</a>', false)
        ->assertDontSee('Menampilkan')
        ->assertDontSee('Agus Wijaya');
});

it('rejects a search longer than 100 characters', function () {
    $url = route('manage.events.registrations', $this->event);

    $this->actingAs($this->organizer)
        ->from($url)
        ->followingRedirects()
        ->get(route('manage.events.registrations', [$this->event, 'search' => str_repeat('a', 101)]))
        ->assertSee('is-invalid')
        ->assertSee('Kolom cari tidak boleh lebih dari 100 karakter.');
});

it('shows 15 per page and keeps the search and the numbering', function () {
    foreach (range(1, 16) as $number) {
        registrant($this->event, 'Peserta '.$number);
    }

    $first = $this->actingAs($this->organizer)
        ->get(route('manage.events.registrations', [$this->event, 'search' => 'Peserta']))
        ->assertSee(e(route('manage.events.registrations', [$this->event, 'search' => 'Peserta', 'page' => 2])), false);
    $second = $this->get(route('manage.events.registrations', [$this->event, 'search' => 'Peserta', 'page' => 2]))
        ->assertSee('Menampilkan 16–16 dari 16 pendaftar');

    expect(registrantRows($first))->toHaveCount(15)
        ->and(registrantRows($second))->toHaveCount(1)
        ->and(registrantRows($second)[0][0])->toBe('16')
        ->and(registrantRows($second)[0][1])->toStartWith('Peserta 16');
});

it('shows an empty state without registrants', function () {
    $this->actingAs($this->organizer)
        ->get(route('manage.events.registrations', $this->event))
        ->assertSee('Belum ada pendaftar')
        ->assertSee('Peserta yang mendaftar akan tampil di sini.')
        ->assertDontSee('Hapus filter')
        ->assertDontSee('Menampilkan')
        ->assertDontSee('<table', false);
});

it('escapes names and emails', function () {
    registrant($this->event, '<b>Budi</b>', ['email' => '"<i>x</i>"@example.com'], [], 'publicParticipant');

    $this->actingAs($this->organizer)
        ->get(route('manage.events.registrations', $this->event))
        ->assertSee('&lt;b&gt;Budi&lt;/b&gt;', false)
        ->assertSee('&quot;&lt;i&gt;x&lt;/i&gt;&quot;@', false)
        ->assertDontSee('<b>Budi</b>', false)
        ->assertDontSee('<i>x</i>', false);
});

it('marks the open tab', function (string $route, string $active) {
    registrant($this->event, 'Budi Santoso');
    registrant($this->event, 'Siti Rahma', [], ['status' => 'waitlisted']);

    $response = $this->actingAs($this->organizer)->get(route($route, $this->event));

    preg_match('/<nav class="eh-tabs.*?<\/nav>/s', $response->getContent(), $tabs);
    preg_match_all('/<a class="active"\s+aria-current="page"[^>]*>([^<]+)<\/a>/', $tabs[0], $current);

    expect($tabs[0])->toContain('>Ringkasan</a>', '>Pendaftar (1)</a>')
        ->and($current[1])->toBe([$active]);
})->with([
    'Ringkasan' => ['manage.events.show', 'Ringkasan'],
    'Pendaftar' => ['manage.events.registrations', 'Pendaftar (1)'],
]);

it('does not lazy load', function () {
    // Laravel reports lazy loading only for models from a result of two or more rows.
    registrant($this->event, 'Budi Santoso');
    registrant($this->event, 'Siti Rahma');

    $this->withoutExceptionHandling()
        ->actingAs($this->organizer)
        ->get(route('manage.events.registrations', $this->event))
        ->assertOk();
});
