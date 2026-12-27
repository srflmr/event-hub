<?php

use App\Models\Event;
use App\Models\Registration;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    $this->travelTo(Carbon::parse('2026-12-06 10:00:00'));
});

/**
 * Create an event for the public detail page, starting on 16 December 2026 at 13.00.
 */
function publicEvent(array $attributes = []): Event
{
    return Event::factory()->for(User::factory()->organizer()->create(['name' => 'Pusat Karier']), 'organizer')->create([
        'title' => 'Seminar Karier: Menjadi Data Analyst',
        'description' => 'Baris pertama.',
        'requirements' => null,
        'category' => 'seminar',
        'format' => 'offline',
        'location' => 'Auditorium Utama',
        'online_url' => null,
        'audience' => 'public',
        'quota' => 20,
        'contact_name' => 'Sekretariat Pusat Karier',
        'contact_phone' => '+6281322221111',
        'starts_at' => '2026-12-16 13:00:00',
        'ends_at' => '2026-12-16 16:00:00',
        'registration_closes_at' => '2026-12-15 23:59:00',
        ...$attributes,
    ]);
}

it('lets a guest open the page', function () {
    $event = publicEvent();

    $this->get(route('events.show', $event))
        ->assertOk()
        ->assertViewIs('events.show')
        ->assertSee('<title>Seminar Karier: Menjadi Data Analyst - Event Hub</title>', false)
        ->assertSee('<a href="'.route('home').'">Beranda</a>', false)
        ->assertSee('Diselenggarakan oleh Pusat Karier')
        ->assertSee('<span class="eh-label-category">Seminar</span>', false)
        ->assertSee('<span class="eh-status eh-status-info">Akan datang</span>', false)
        ->assertSee('<time datetime="2026-12-16T13:00:00+07:00">Rabu, 16 Desember 2026</time>', false)
        ->assertSee('13.00–16.00 WIB')
        ->assertSee('Onsite')
        ->assertSee('Auditorium Utama')
        ->assertSee('Selasa, 15 Desember 2026 23.59 WIB')
        ->assertSee('Umum')
        ->assertSee('Sekretariat Pusat Karier')
        ->assertSee('<a href="tel:+6281322221111">0813-2222-1111</a>', false)
        ->assertDontSee('Tautan kegiatan dibagikan kepada peserta terdaftar.');
});

it('returns 404 for an unknown event', function () {
    $this->get(route('events.show', 999))->assertNotFound();
});

it('shows the quota with the waitlist and a capped bar', function (int $quota, int $registered, int $waitlisted, string $text, int $width) {
    $event = publicEvent(['quota' => $quota]);
    Registration::factory()->count($registered)->for($event)->create();
    Registration::factory()->count($waitlisted)->for($event)->create(['status' => 'waitlisted']);

    $this->get(route('events.show', $event))
        ->assertSee($text)
        ->assertSee('<span style="width: '.$width.'%"></span>', false);
})->with([
    'empty' => [20, 0, 0, 'Terisi 0 dari 20', 0],
    'partly filled' => [3, 1, 0, 'Terisi 1 dari 3', 33],
    'full with a waitlist' => [2, 2, 3, 'Terisi 2 dari 2, antrean 3', 100],
]);

it('never prints the online link', function (string $format, string $location) {
    $event = publicEvent([
        'format' => $format,
        'location' => $format === 'online' ? null : 'Auditorium Utama',
        'online_url' => 'https://meet.example.com/rahasia-xyz',
    ]);

    $this->actingAs(User::factory()->student()->create())
        ->get(route('events.show', $event))
        ->assertSee($location)
        ->assertSee('Tautan kegiatan dibagikan kepada peserta terdaftar.')
        ->assertDontSee('rahasia-xyz');
})->with([
    'online' => ['online', 'Online'],
    'hybrid' => ['hybrid', 'Auditorium Utama'],
]);

it('shows the action for each visitor', function (string $actor, array $attributes, int $registered, string $text) {
    $event = publicEvent($attributes);
    Registration::factory()->count($registered)->for($event)->create();

    if ($actor !== 'guest') {
        $this->actingAs(User::factory()->{$actor}()->create());
    }

    $response = $this->get(route('events.show', $event))->assertOk();

    // The block appears twice: under the head on phones and in the info card from 768px.
    expect(substr_count($response->getContent(), $text))->toBe(2);
})->with([
    'guest' => ['guest', [], 0, 'Masuk untuk mendaftar'],
    'organizer' => ['organizer', [], 0, 'Akun penyelenggara dan admin tidak bisa mendaftar kegiatan.'],
    'admin' => ['admin', [], 0, 'Akun penyelenggara dan admin tidak bisa mendaftar kegiatan.'],
    'participant with seats' => ['student', ['quota' => 5], 2, 'Sisa 3 kursi.'],
    'participant when full' => ['student', ['quota' => 2], 2, '<p class="eh-status-box-title">Kuota penuh</p>'],
    'registration closed' => ['guest', ['registration_closes_at' => '2026-12-05 23:59:00'], 0, 'Batas pendaftaran <time datetime="2026-12-05T23:59:00+07:00">Sabtu, 5 Desember 2026 23.59 WIB</time>'],
    'started' => ['student', ['starts_at' => '2026-12-06 09:00:00', 'ends_at' => '2026-12-06 12:00:00', 'registration_closes_at' => '2026-12-06 09:00:00'], 0, '<p class="eh-status-box-title">Pendaftaran ditutup</p>'],
    'cancelled' => ['guest', ['cancelled_at' => '2026-12-05 10:00:00'], 0, 'Kegiatan ini dibatalkan oleh penyelenggara. Pendaftar sudah diberi tahu.'],
]);

it('links guests to the login page', function () {
    $this->get(route('events.show', publicEvent()))
        ->assertSee('<a class="btn btn-primary" href="'.route('login').'">Masuk untuk mendaftar</a>', false)
        ->assertSee('Pendaftaran membutuhkan akun yang emailnya sudah diverifikasi.');
});

it('shows the cancelled status and only the cancellation notice', function () {
    $this->get(route('events.show', publicEvent(['cancelled_at' => '2026-12-05 10:00:00'])))
        ->assertSee('<span class="eh-status eh-status-neutral">Dibatalkan</span>', false)
        ->assertSee('Kegiatan ini dibatalkan oleh penyelenggara.')
        ->assertDontSee('Pendaftaran ditutup')
        ->assertDontSee('Masuk untuk mendaftar');
});

it('keeps line breaks in the description and requirements and escapes html', function () {
    $event = publicEvent([
        'description' => "Baris pertama.\nBaris <b>kedua</b>.",
        'requirements' => "Membawa laptop.\nMembawa KTM.",
    ]);

    $this->get(route('events.show', $event))
        ->assertSee('Baris pertama.<br />'."\n".'Baris &lt;b&gt;kedua&lt;/b&gt;.', false)
        ->assertSee('Syarat peserta')
        ->assertSee('Membawa laptop.<br />'."\n".'Membawa KTM.', false);
});

it('hides the requirements when there are none', function () {
    $this->get(route('events.show', publicEvent()))->assertDontSee('Syarat peserta');
});

it('clamps the description but not the requirements', function () {
    $event = publicEvent(['requirements' => 'Membawa laptop.']);

    $this->get(route('events.show', $event))
        ->assertSee('<div class="eh-long-text eh-long-text-description" data-long-text>', false)
        ->assertSee('<p class="eh-text-lines eh-long-text-body mb-0">Baris pertama.</p>', false)
        ->assertSee('<button type="button" class="btn btn-link eh-long-text-toggle" aria-expanded="false" hidden>', false)
        ->assertSee('<p class="eh-text-lines mb-0">Membawa laptop.</p>', false)
        ->assertSee(asset('js/long-text.js'), false);
});

it('shows the default poster when none was uploaded', function () {
    $this->get(route('events.show', publicEvent()))
        ->assertSee('<img src="'.asset('images/poster-default.svg').'" alt=""', false)
        ->assertSee('<span class="eh-date-block-month">Des</span>', false)
        ->assertSee('<span class="eh-date-block-day">16</span>', false);
});

it('shows the uploaded poster', function () {
    $event = publicEvent(['poster' => 'posters/data-analyst.jpg']);

    $this->get(route('events.show', $event))
        ->assertSee('<img src="'.Storage::disk('public')->url('posters/data-analyst.jpg').'" alt="Poster Seminar Karier: Menjadi Data Analyst"', false);
});

it('shows the register form when registration is open', function () {
    $event = publicEvent(['quota' => 5]);

    $response = $this->actingAs(User::factory()->student()->create())
        ->get(route('events.show', $event))
        ->assertSee('Sisa 5 kursi.')
        ->assertSee('name="_token"', false);

    expect(substr_count($response->getContent(), '<form method="POST" action="'.route('events.registration.store', $event).'">'))->toBe(2)
        ->and(substr_count($response->getContent(), '<button type="submit" class="btn btn-primary">Daftar kegiatan</button>'))->toBe(2);
});

it('has no register form in any other state', function (?string $actor, array $userAttributes, array $attributes) {
    if ($actor !== null) {
        $this->actingAs(User::factory()->{$actor}()->create($userAttributes));
    }

    $event = publicEvent($attributes);

    $this->get(route('events.show', $event))
        ->assertOk()
        ->assertDontSee(route('events.registration.store', $event));
})->with([
    'cancelled' => ['student', [], ['cancelled_at' => '2026-12-05 10:00:00']],
    'closed' => ['student', [], ['registration_closes_at' => '2026-12-05 23:59:00']],
    'guest' => [null, [], []],
    'organizer' => ['organizer', [], []],
    'unverified' => ['student', ['email_verified_at' => null], []],
    'not eligible' => ['staff', [], ['audience' => 'students']],
    'full' => ['student', [], ['quota' => 0]],
]);

it('asks unverified participants to verify their email', function () {
    $this->actingAs(User::factory()->student()->unverified()->create())
        ->get(route('events.show', publicEvent()))
        ->assertSee('Verifikasi email Anda dulu untuk mendaftar kegiatan.')
        ->assertSee('<a class="btn btn-outline-primary mt-3" href="'.route('verification.notice').'">Verifikasi email</a>', false);
});

it('explains why a participant is not eligible', function (string $actor, array $userAttributes, string $audience, string $message) {
    $this->actingAs(User::factory()->{$actor}()->create($userAttributes))
        ->get(route('events.show', publicEvent(['audience' => $audience])))
        ->assertSee('<p class="eh-status-box-title">'.$message.'</p>', false)
        ->assertDontSee('disabled>Daftar kegiatan', false);
})->with([
    'students only' => ['staff', [], 'students', 'Kegiatan ini khusus mahasiswa.'],
    'campus only' => ['publicParticipant', [], 'campus', 'Kegiatan ini khusus warga kampus.'],
    'deactivated' => ['student', ['deactivated_at' => '2026-12-05 10:00:00'], 'public', 'Akun Anda tidak bisa mendaftar kegiatan ini.'],
]);

it('says that all seats are taken', function () {
    $event = publicEvent(['quota' => 1]);
    Registration::factory()->for($event)->create();

    $this->actingAs(User::factory()->student()->create())
        ->get(route('events.show', $event))
        ->assertSee('<p class="eh-status-box-title">Kuota penuh</p>', false)
        ->assertDontSee('Semua kursi sudah terisi.')
        ->assertDontSee('disabled>Kuota penuh', false);
});

it('links the conflicting event, escapes its title and asks for a confirmation', function () {
    $user = User::factory()->student()->create();
    $other = publicEvent(['title' => 'Workshop <b>Foto</b>']);
    Registration::factory()->for($other)->for($user)->create();

    $response = $this->actingAs($user)
        ->get(route('events.show', publicEvent()))
        ->assertSee('Jadwal kegiatan ini bentrok dengan <a href="'.route('events.show', $other).'">Workshop &lt;b&gt;Foto&lt;/b&gt;</a>.', false)
        ->assertSee('Workshop <b>Foto</b> ('.$other->schedule_label.')')
        ->assertSee('Anda tetap bisa terdaftar di keduanya.')
        ->assertSee('Tetap daftar');

    expect(substr_count($response->getContent(), 'data-bs-target="#conflict-modal"'))->toBe(2)
        ->and(substr_count($response->getContent(), 'name="confirm_conflict" value="1"'))->toBe(1);
});

it('names every conflicting event', function () {
    $user = User::factory()->student()->create();

    foreach (['Workshop Foto', 'Lomba Poster', 'Kuliah Umum'] as $title) {
        Registration::factory()->for(publicEvent(['title' => $title]))->for($user)->create();
    }

    $response = $this->actingAs($user)->get(route('events.show', publicEvent()))->assertSee('Anda tetap bisa terdaftar di semuanya.');

    expect(strip_tags($response->getContent()))->toContain('Jadwal kegiatan ini bentrok dengan Workshop Foto, Lomba Poster, dan Kuliah Umum.');
});

it('shows the ticket and one cancel modal to a registered participant', function () {
    $event = publicEvent();
    $registration = Registration::factory()->for($event)->create();

    $response = $this->actingAs($registration->user)
        ->get(route('events.show', $event))
        ->assertSee('Anda terdaftar')
        ->assertSee('<span class="eh-stamp">Terdaftar</span>', false)
        ->assertSee('Kegiatan ini tercatat di <a href="'.route('my-events.index').'">Kegiatan saya</a>.', false)
        ->assertSee('Batas pembatalan <time datetime="2026-12-16T12:00:00+07:00">Rabu, 16 Desember 2026 12.00 WIB</time>', false)
        ->assertSee('Kursi Anda di Seminar Karier: Menjadi Data Analyst akan dilepas.');

    expect(substr_count($response->getContent(), 'data-bs-target="#cancel-registration-modal"'))->toBe(2)
        ->and(substr_count($response->getContent(), 'id="cancel-registration-modal"'))->toBe(1)
        ->and(substr_count($response->getContent(), 'action="'.route('events.registration.destroy', $event).'"'))->toBe(1)
        ->and(substr_count($response->getContent(), '<input type="hidden" name="_method" value="DELETE">'))->toBe(1);
});

it('hides the cancel button in the last hour before the start', function () {
    $registration = Registration::factory()->for(publicEvent())->create();
    $this->travelTo('2026-12-16 12:01:00');

    $this->actingAs($registration->user)
        ->get(route('events.show', $registration->event))
        ->assertSee('Anda terdaftar')
        ->assertSee('Batas pembatalan sudah lewat.')
        ->assertDontSee('cancel-registration-modal');
});

it('shows the attendance code form while an event is ongoing without duplicate ids', function () {
    $event = publicEvent(['starts_at' => '2026-12-06 09:00:00', 'ends_at' => '2026-12-06 12:00:00', 'registration_closes_at' => '2026-12-06 08:00:00']);
    $registration = Registration::factory()->for($event)->create();

    $response = $this->actingAs($registration->user)
        ->get(route('events.show', $event))
        ->assertOk()
        ->assertSee('Anda terdaftar')
        ->assertSee('Kode hadir dibacakan panitia saat kegiatan.')
        ->assertSee('Kode dari panitia')
        ->assertSee('Kirim kode')
        ->assertSee('Hanya aktif selama jam kegiatan, untuk peserta terdaftar. Dibatasi 5 kali per menit.')
        ->assertDontSee('Batalkan pendaftaran')
        ->assertDontSee('cancel-registration-modal');

    preg_match_all('/\bid="([^"]+)"/', $response->getContent(), $matches);

    expect($matches[1])->toContain('attendance-code-top', 'attendance-code-inline')
        ->and(count($matches[1]))->toBe(count(array_unique($matches[1])));
});

it('shows the recorded attendance state once attendance is recorded', function () {
    $event = publicEvent(['starts_at' => '2026-12-06 09:00:00', 'ends_at' => '2026-12-06 12:00:00', 'registration_closes_at' => '2026-12-06 08:00:00']);
    $registration = Registration::factory()->for($event)->attended('2026-12-06 09:15:00')->create();

    $this->actingAs($registration->user)
        ->get(route('events.show', $event))
        ->assertOk()
        ->assertSee('Kehadiran tercatat')
        ->assertSee('Kehadiran Anda tercatat.')
        ->assertSee('<span class="eh-stamp">Hadir</span>', false)
        ->assertSee('eh-ticket-attended')
        ->assertDontSee('Kirim kode')
        ->assertDontSee('cancel-registration-modal');
});

it('shows the missed attendance state after the event finishes without attendance', function () {
    $event = publicEvent(['starts_at' => '2026-12-05 09:00:00', 'ends_at' => '2026-12-05 12:00:00', 'registration_closes_at' => '2026-12-05 08:00:00']);
    $registration = Registration::factory()->for($event)->create();

    $this->actingAs($registration->user)
        ->get(route('events.show', $event))
        ->assertOk()
        ->assertSee('Anda terdaftar')
        ->assertSee('Kehadiran Anda tidak tercatat.')
        ->assertSee('<span class="eh-stamp">Terdaftar</span>', false)
        ->assertDontSee('Kirim kode')
        ->assertDontSee('cancel-registration-modal');
});

it('has no cancel modal for visitors without a registration', function () {
    $this->actingAs(User::factory()->student()->create())
        ->get(route('events.show', publicEvent()))
        ->assertDontSee('cancel-registration-modal');
});

it('shows the escaped online link to registered participants', function (string $format, array $eventAttributes, bool $attended = false) {
    $event = publicEvent([
        'format' => $format,
        'online_url' => 'https://meet.example.com/a?x=1&y="><b>',
        ...$eventAttributes,
    ]);
    $registration = Registration::factory()->for($event)->when($attended, fn ($factory) => $factory->attended())->create();
    $url = 'https://meet.example.com/a?x=1&amp;y=&quot;&gt;&lt;b&gt;';

    $this->actingAs($registration->user)
        ->get(route('events.show', $event))
        ->assertSee('<div><a href="'.$url.'" class="text-break" rel="noopener noreferrer">'.$url.'</a></div>', false)
        ->assertDontSee('Tautan kegiatan dibagikan kepada peserta terdaftar.');
})->with([
    'online' => ['online', ['location' => null]],
    'hybrid' => ['hybrid', []],
    'attendance open' => ['online', ['location' => null, 'starts_at' => '2026-12-06 09:00:00', 'ends_at' => '2026-12-06 12:00:00']],
    'attended' => ['online', ['location' => null, 'starts_at' => '2026-12-06 09:00:00', 'ends_at' => '2026-12-06 12:00:00'], true],
    'not attended' => ['online', ['location' => null, 'starts_at' => '2026-12-05 09:00:00', 'ends_at' => '2026-12-05 12:00:00']],
]);

it('hides the online link from waitlisted participants and after a cancellation', function (string $status, ?string $cancelledAt) {
    $event = publicEvent(['format' => 'online', 'online_url' => 'https://meet.example.com/rahasia-xyz', 'cancelled_at' => $cancelledAt]);
    $registration = Registration::factory()->for($event)->create(['status' => $status]);

    $this->actingAs($registration->user)
        ->get(route('events.show', $event))
        ->assertSee('Tautan kegiatan dibagikan kepada peserta terdaftar.')
        ->assertDontSee('rahasia-xyz');
})->with([
    'waitlisted' => ['waitlisted', null],
    'cancelled event' => ['registered', '2026-12-05 10:00:00'],
]);
