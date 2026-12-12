<?php

use App\Models\Event;
use App\Models\Registration;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;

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

it('shows the Kehadiran tab to the event organizer and admins', function (string $actor) {
    $user = $actor === 'admin' ? User::factory()->admin()->create() : $this->organizer;

    $this->actingAs($user)
        ->get(route('manage.events.attendance', $this->event))
        ->assertOk()
        ->assertViewIs('manage.attendance.index')
        ->assertSee('<title>Seminar Karier - Kehadiran - Kelola kegiatan - Event Hub</title>', false)
        ->assertSee('<h1 class="h2 mb-2">Seminar Karier</h1>', false)
        ->assertSee('id="cancel-event-modal"', false)
        ->assertSee('Kode hadir')
        ->assertSee('Belum ada kode hadir.')
        ->assertSee('Buat kode')
        ->assertSee('Kode lama tidak berlaku lagi setelah Buat kode baru.')
        ->assertSee('<time datetime="2026-12-16T13:00:00+07:00">Rabu, 16 Desember 2026 13.00–16.00 WIB</time>', false)
        ->assertSee('Pengisian kode dibatasi 5 kali per menit.');
})->with(['organizer', 'admin']);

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
    Registration::factory()->for($this->event)->create(['attended_at' => '2026-12-16 13:15:00']);
    Registration::factory()->for($this->event)->create(['attended_at' => null]);
    Registration::factory()->for($this->event)->create(['status' => 'waitlisted', 'attended_at' => null]);
    Registration::factory()->for(Event::factory()->for($this->organizer, 'organizer')->create())->create(['attended_at' => '2026-12-16 13:15:00']);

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
    $this->withoutExceptionHandling()
        ->actingAs($this->organizer)
        ->get(route('manage.events.attendance', $this->event))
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
