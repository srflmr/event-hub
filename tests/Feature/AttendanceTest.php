<?php

use App\Models\Event;
use App\Models\Registration;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;

beforeEach(function () {
    Notification::fake();
    $this->travelTo(Carbon::parse('2026-12-06 10:00:00'));
    $this->user = User::factory()->student()->create();
});

/**
 * Create an ongoing event with an attendance code.
 */
function ongoingAttendanceEvent(array $attributes = []): Event
{
    return Event::factory()->create([
        'starts_at' => '2026-12-06 09:00:00',
        'ends_at' => '2026-12-06 12:00:00',
        'registration_closes_at' => '2026-12-06 08:00:00',
        'attendance_code' => 'K7Q2PX',
        'cancelled_at' => null,
        ...$attributes,
    ]);
}

it('records attendance and redirects to the event detail page', function () {
    $event = ongoingAttendanceEvent();
    $registration = Registration::factory()->for($event)->for($this->user)->create();

    $this->actingAs($this->user)
        ->post(route('events.attendance.store', $event), ['code' => 'k7q-2px'])
        ->assertRedirect(route('events.show', $event))
        ->assertSessionHas('success', 'Kehadiran Anda tercatat.');

    expect($registration->fresh()->attended_at->format('Y-m-d H:i:s'))->toBe('2026-12-06 10:00:00');
    Notification::assertNothingSent();
});

it('shows a field error and keeps old input when the code is wrong', function () {
    $event = ongoingAttendanceEvent();
    $registration = Registration::factory()->for($event)->for($this->user)->create();

    $this->actingAs($this->user)
        ->from(route('events.show', $event))
        ->post(route('events.attendance.store', $event), ['code' => 'WRONG1'])
        ->assertRedirect(route('events.show', $event))
        ->assertSessionHasErrors(['code' => 'Kode hadir salah.'])
        ->assertSessionHas('_old_input.code', 'WRONG1');

    expect($registration->fresh()->attended_at)->toBeNull();
    Notification::assertNothingSent();
});

it('returns back with an error message for other attendance refusals', function (string $scenario, array $eventAttributes, string $registrationState, string $message) {
    $event = ongoingAttendanceEvent($eventAttributes);
    $registration = match ($registrationState) {
        'registered' => Registration::factory()->for($event)->for($this->user)->create(),
        'attended' => Registration::factory()->for($event)->for($this->user)->create(['attended_at' => '2026-12-06 09:30:00']),
        'waitlisted' => Registration::factory()->for($event)->for($this->user)->create(['status' => 'waitlisted']),
        'none' => null,
    };

    $this->actingAs($this->user)
        ->from(route('events.show', $event))
        ->post(route('events.attendance.store', $event), ['code' => 'K7Q2PX'])
        ->assertRedirect(route('events.show', $event))
        ->assertSessionHas('error', $message)
        ->assertSessionMissing('success');

    if ($registration !== null && $registrationState !== 'attended') {
        expect($registration->fresh()->attended_at)->toBeNull();
    }

    Notification::assertNothingSent();
})->with([
    'not ongoing before start' => ['upcoming', ['starts_at' => '2026-12-06 11:00:00', 'ends_at' => '2026-12-06 13:00:00'], 'registered', 'Kode hadir hanya bisa dimasukkan selama kegiatan berlangsung.'],
    'not ongoing after end' => ['finished', ['starts_at' => '2026-12-05 09:00:00', 'ends_at' => '2026-12-05 12:00:00'], 'registered', 'Kode hadir hanya bisa dimasukkan selama kegiatan berlangsung.'],
    'not ongoing cancelled' => ['cancelled', ['cancelled_at' => '2026-12-06 09:30:00'], 'registered', 'Kode hadir hanya bisa dimasukkan selama kegiatan berlangsung.'],
    'no code' => ['no_code', ['attendance_code' => null], 'registered', 'Panitia belum membuat kode hadir.'],
    'already attended' => ['already_attended', [], 'attended', 'Kehadiran Anda sudah tercatat.'],
    'not registered' => ['none', [], 'none', 'Anda belum terdaftar di kegiatan ini.'],
    'waitlisted' => ['waitlisted', [], 'waitlisted', 'Anda belum terdaftar di kegiatan ini.'],
]);

it('requires a valid code input', function (array $payload) {
    $event = ongoingAttendanceEvent();
    Registration::factory()->for($event)->for($this->user)->create();

    $this->actingAs($this->user)
        ->from(route('events.show', $event))
        ->post(route('events.attendance.store', $event), $payload)
        ->assertRedirect(route('events.show', $event))
        ->assertSessionHasErrors('code');
})->with([
    'missing' => [[]],
    'empty' => [['code' => '']],
    'too long' => [['code' => str_repeat('A', 21)]],
]);

it('redirects guests to login and unverified participants to verification notice', function (?string $actor, string $routeName) {
    $event = ongoingAttendanceEvent();

    if ($actor !== null) {
        $this->actingAs(User::factory()->student()->unverified()->create());
    }

    $this->post(route('events.attendance.store', $event), ['code' => 'K7Q2PX'])
        ->assertRedirect(route($routeName));
})->with([
    'guest' => [null, 'login'],
    'unverified participant' => ['unverified', 'verification.notice'],
]);

it('forbids organizers and admins', function (string $role) {
    $event = ongoingAttendanceEvent();

    $this->actingAs(User::factory()->{$role}()->create())
        ->post(route('events.attendance.store', $event), ['code' => 'K7Q2PX'])
        ->assertForbidden();
})->with(['organizer', 'admin']);

it('limits attendance code attempts to 5 per minute', function () {
    $event = ongoingAttendanceEvent();
    $registration = Registration::factory()->for($event)->for($this->user)->create();

    $this->actingAs($this->user)->from(route('events.show', $event));

    foreach (range(1, 5) as $ignored) {
        $this->post(route('events.attendance.store', $event), ['code' => 'WRONG1'])
            ->assertRedirect(route('events.show', $event))
            ->assertSessionHasErrors(['code' => 'Kode hadir salah.']);
    }

    $this->post(route('events.attendance.store', $event), ['code' => 'K7Q2PX'])
        ->assertTooManyRequests();

    expect($registration->fresh()->attended_at)->toBeNull();
});
