<?php

use App\Exceptions\RegistrationRefused;
use App\Models\Event;
use App\Models\EventSubmission;
use App\Models\Registration;
use App\Models\User;
use App\Notifications\RegistrationConfirmed;
use App\Notifications\RegistrationReceived;
use App\Notifications\SeatReceived;
use App\Services\EventSubmissionService;
use App\Services\RegistrationService;
use Illuminate\Support\Facades\Notification;

beforeEach(function () {
    Notification::fake();
    $this->travelTo('2026-12-06 10:00:00');
    $this->user = User::factory()->student()->create();
    $this->event = fullEvent();
});

/**
 * Create an event with a waitlist whose only seat is taken, on 16 December 2026 at 13.00–16.00.
 */
function fullEvent(array $attributes = []): Event
{
    $event = Event::factory()->create([
        'title' => 'Seminar Karier',
        'audience' => 'public',
        'quota' => 1,
        'starts_at' => '2026-12-16 13:00:00',
        'ends_at' => '2026-12-16 16:00:00',
        'registration_closes_at' => '2026-12-15 23:59:00',
        'waitlist_status' => 'open',
        ...$attributes,
    ]);
    Registration::factory()->for($event)->create();

    return $event;
}

/**
 * Add a person to the end of the waitlist.
 */
function waiting(Event $event, ?User $user = null): Registration
{
    return Registration::factory()->for($event)->for($user ?? User::factory()->student()->create())->create(['status' => 'waitlisted', 'created_at' => now()->subDay()]);
}

it('puts a participant at the end of the waitlist and tells nobody', function () {
    waiting($this->event);

    $this->actingAs($this->user)
        ->get(route('events.show', $this->event))
        ->assertSee('Ikut antrean')
        ->assertSee('Anda akan berada di antrean nomor 2.')
        ->assertDontSee('Kuota penuh');

    $this->actingAs($this->user)
        ->post(route('events.waitlist.store', $this->event))
        ->assertRedirect(route('events.show', $this->event))
        ->assertSessionHas('success', 'Anda berada di antrean nomor 2.');

    $this->assertDatabaseHas('registrations', ['event_id' => $this->event->id, 'user_id' => $this->user->id, 'status' => 'waitlisted']);
    Notification::assertNothingSent();

    $this->actingAs($this->user)
        ->get(route('events.show', $this->event))
        ->assertSee('Antrean nomor 2')
        ->assertSee('Anda otomatis terdaftar jika ada kursi kosong.')
        ->assertSee('id="leave-waitlist-modal"', false);
});

it('registers right away when a seat became free meanwhile', function () {
    $this->event->registrations()->delete();

    $this->actingAs($this->user)
        ->post(route('events.waitlist.store', $this->event))
        ->assertSessionHas('success', 'Anda terdaftar. Kegiatan ini ada di Kegiatan saya.');

    $this->assertDatabaseHas('registrations', ['user_id' => $this->user->id, 'status' => 'registered']);
    Notification::assertSentTo($this->user, RegistrationConfirmed::class);
});

it('refuses the waitlist by the same rules as a registration', function (array $attributes, string $message) {
    $event = fullEvent($attributes);

    $this->actingAs(User::factory()->staff()->create())
        ->from(route('events.show', $event))
        ->post(route('events.waitlist.store', $event))
        ->assertRedirect(route('events.show', $event))
        ->assertSessionHas('error', $message);

    expect($event->registrations()->count())->toBe(1);
})->with([
    'waitlist off' => [['waitlist_status' => 'off'], 'Kuota kegiatan sudah penuh.'],
    'waitlist closed' => [['waitlist_status' => 'closed'], 'Kuota kegiatan sudah penuh.'],
    'registration closed' => [['registration_closes_at' => '2026-12-06 09:59:00'], 'Pendaftaran sudah ditutup.'],
    'other audience' => [['audience' => 'students'], 'Kegiatan ini khusus mahasiswa.'],
]);

it('says that the quota is full when the waitlist is off or closed', function (string $status, bool $closed) {
    $event = fullEvent(['waitlist_status' => $status]);

    $response = $this->actingAs($this->user)->get(route('events.show', $event))->assertSee('Kuota penuh')->assertDontSee('Ikut antrean');

    $closed ? $response->assertSee('Antrean ditutup.') : $response->assertDontSee('Antrean ditutup.');
})->with([
    'off' => ['off', false],
    'closed' => ['closed', true],
]);

it('points to the waitlist when someone registers for a full event', function () {
    expect(fn () => app(RegistrationService::class)->register($this->user, $this->event))
        ->toThrow(RegistrationRefused::class, 'Kuota kegiatan sudah penuh. Anda bisa ikut antrean.');
});

it('asks for a confirmation when the waitlist event overlaps another one', function () {
    $other = Event::factory()->create(['title' => 'Workshop Foto', 'starts_at' => '2026-12-16 14:00:00', 'ends_at' => '2026-12-16 15:00:00']);
    Registration::factory()->for($other)->for($this->user)->create();

    $this->actingAs($this->user)
        ->get(route('events.show', $this->event))
        ->assertSee('Tetap ikut antrean')
        ->assertSee('action="'.route('events.waitlist.store', $this->event).'"', false)
        ->assertDontSee('Tetap daftar');

    $this->actingAs($this->user)
        ->post(route('events.waitlist.store', $this->event))
        ->assertSessionHas('error', 'Jadwal kegiatan ini bentrok dengan Workshop Foto.');
    $this->actingAs($this->user)
        ->post(route('events.waitlist.store', $this->event), ['confirm_conflict' => '1'])
        ->assertSessionHas('success', 'Anda berada di antrean nomor 1.');
});

it('lets a participant leave the waitlist and moves the others up', function () {
    waiting($this->event, $this->user);
    $next = waiting($this->event);

    $this->actingAs($this->user)
        ->from(route('events.show', $this->event))
        ->delete(route('events.waitlist.destroy', $this->event))
        ->assertRedirect(route('events.show', $this->event))
        ->assertSessionHas('success', 'Anda meninggalkan antrean.');

    $this->assertDatabaseMissing('registrations', ['user_id' => $this->user->id]);
    expect($next->waitlistNumber())->toBe(1);
});

it('does not cancel a registration or the place of someone else through the waitlist', function () {
    $registered = $this->event->registrations()->sole();
    $other = waiting($this->event);

    foreach ([$registered->user, $this->user] as $user) {
        $this->actingAs($user)->delete(route('events.waitlist.destroy', $this->event))->assertSessionHas('error', 'Anda tidak berada di antrean kegiatan ini.');
    }

    $this->assertModelExists($registered);
    $this->assertModelExists($other);
});

it('gives the seat of a cancelled registration to the first in the waitlist', function () {
    $first = waiting($this->event, $this->user);
    $second = waiting($this->event);
    $cancelling = $this->event->registrations()->where('status', 'registered')->sole()->user;

    $this->actingAs($cancelling)->delete(route('events.registration.destroy', $this->event))->assertSessionHas('success', 'Pendaftaran dibatalkan.');

    expect($first->fresh())->status->toBe('registered')->created_at->toDateTimeString()->toBe('2026-12-06 10:00:00')
        ->and($second->fresh()->status)->toBe('waitlisted')
        ->and($second->waitlistNumber())->toBe(1);
    Notification::assertSentTo($this->user, SeatReceived::class, fn (SeatReceived $notification) => $notification->conflicts === []);
    Notification::assertSentTo($this->event->organizer, RegistrationReceived::class);
    Notification::assertNotSentTo($second->user, SeatReceived::class);
    Notification::assertNotSentTo($this->user, RegistrationConfirmed::class);
});

it('gives the seat despite a schedule conflict and names the conflict', function () {
    $other = Event::factory()->create(['title' => 'Workshop *Foto*', 'starts_at' => '2026-12-16 14:00:00', 'ends_at' => '2026-12-16 15:00:00']);
    Registration::factory()->for($other)->for($this->user)->create();
    waiting($this->event, $this->user);

    app(RegistrationService::class)->cancel($this->event->registrations()->where('status', 'registered')->sole()->user, $this->event);

    Notification::assertSentTo($this->user, function (SeatReceived $notification) {
        $html = (string) $notification->toMail($this->user)->render();

        return $notification->toArray($this->user)['message'] === 'Anda mendapat kursi: Seminar Karier'
            && str_contains($html, 'Jadwalnya bentrok dengan Workshop *Foto*.')
            && str_contains($html, 'Pendaftaran bisa dibatalkan di halaman detail kegiatan sampai Rabu, 16 Desember 2026 12.00 WIB.');
    });
});

it('gives no seat once registration has closed', function () {
    $waiting = waiting($this->event);
    $this->travelTo('2026-12-16 08:00:00');

    app(RegistrationService::class)->cancel($this->event->registrations()->where('status', 'registered')->sole()->user, $this->event);

    expect($waiting->fresh()->status)->toBe('waitlisted');
    Notification::assertNothingSent();

    $this->actingAs($waiting->user)->get(route('events.show', $this->event))->assertSee('Pendaftaran ditutup')->assertDontSee('Tinggalkan antrean');
});

it('fills the seats of a raised quota, also from a closed waitlist', function (string $actor) {
    $this->event->forceFill(['waitlist_status' => 'closed'])->save();
    $waiting = collect([waiting($this->event), waiting($this->event), waiting($this->event)]);
    $admin = User::factory()->admin()->create();
    $service = app(EventSubmissionService::class);

    if ($actor === 'admin') {
        $service->save($admin, $this->event, ['quota' => 3, 'audience' => 'public']);
    } else {
        $submission = EventSubmission::factory()->for($this->event)->create(['type' => 'update', 'changes' => ['quota' => ['old' => 1, 'new' => 3]]])->refresh();
        $service->approve($admin, $this->event, [$submission->id => $submission->version()]);
    }

    expect($waiting->map->fresh()->pluck('status')->all())->toBe(['registered', 'registered', 'waitlisted']);
    Notification::assertSentToTimes($waiting[0]->user, SeatReceived::class, 1);
})->with(['admin', 'approved submission']);

it('keeps organizers and admins out of the waitlist', function (string $role) {
    $this->actingAs(User::factory()->{$role}()->create())->post(route('events.waitlist.store', $this->event))->assertForbidden();
})->with(['organizer', 'admin']);
