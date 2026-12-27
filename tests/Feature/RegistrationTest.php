<?php

use App\Models\Event;
use App\Models\Registration;
use App\Models\User;
use App\Notifications\RegistrationConfirmed;
use App\Notifications\RegistrationReceived;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;

beforeEach(function () {
    Notification::fake();
    $this->travelTo(Carbon::parse('2026-12-06 10:00:00'));
    $this->user = User::factory()->student()->create();
});

/**
 * Create an event open for registration, on 16 December 2026 at 13.00–16.00.
 */
function registrationEvent(array $attributes = []): Event
{
    return Event::factory()->create([
        'audience' => 'public',
        'quota' => 20,
        'starts_at' => '2026-12-16 13:00:00',
        'ends_at' => '2026-12-16 16:00:00',
        'registration_closes_at' => '2026-12-15 23:59:00',
        ...$attributes,
    ]);
}

describe('store', function () {
    it('registers the participant and returns to the event', function () {
        $event = registrationEvent();

        $this->actingAs($this->user)
            ->post(route('events.registration.store', $event))
            ->assertRedirect(route('events.show', $event))
            ->assertSessionHas('success', 'Anda terdaftar. Kegiatan ini ada di Kegiatan saya.');

        $this->assertDatabaseCount('registrations', 1);
        $this->assertDatabaseHas('registrations', ['event_id' => $event->id, 'user_id' => $this->user->id, 'status' => 'registered']);
        Notification::assertCount(2);
        Notification::assertSentTo($this->user, fn (RegistrationConfirmed $notification) => $notification->event->is($event));
        Notification::assertSentTo($event->organizer, fn (RegistrationReceived $notification) => $notification->event->is($event)
            && $notification->participant->is($this->user));
    });

    it('returns back with the refusal and writes nothing', function (string $actor, array $attributes, string $message) {
        $event = registrationEvent($attributes);

        $this->actingAs(User::factory()->{$actor}()->create())
            ->from(route('events.show', $event))
            ->post(route('events.registration.store', $event))
            ->assertRedirect(route('events.show', $event))
            ->assertSessionHas('error', $message)
            ->assertSessionMissing('success');

        $this->assertDatabaseEmpty('registrations');
        Notification::assertNothingSent();
    })->with([
        'cancelled' => ['student', ['cancelled_at' => '2026-12-05 10:00:00'], 'Kegiatan ini dibatalkan oleh penyelenggara.'],
        'closed' => ['student', ['registration_closes_at' => '2026-12-06 09:59:00'], 'Pendaftaran sudah ditutup.'],
        'students only' => ['staff', ['audience' => 'students'], 'Kegiatan ini khusus mahasiswa.'],
        'campus only' => ['publicParticipant', ['audience' => 'campus'], 'Kegiatan ini khusus warga kampus.'],
    ]);

    it('refuses a second registration', function () {
        $event = registrationEvent();
        Registration::factory()->for($event)->for($this->user)->create();

        $this->actingAs($this->user)
            ->from(route('events.show', $event))
            ->post(route('events.registration.store', $event))
            ->assertRedirect(route('events.show', $event))
            ->assertSessionHas('error', 'Anda sudah terdaftar di kegiatan ini.');

        $this->assertDatabaseCount('registrations', 1);
        Notification::assertNothingSent();
    });

    it('refuses a full event', function () {
        $event = registrationEvent(['quota' => 1]);
        Registration::factory()->for($event)->create();

        $this->actingAs($this->user)
            ->from(route('events.show', $event))
            ->post(route('events.registration.store', $event))
            ->assertRedirect(route('events.show', $event))
            ->assertSessionHas('error', 'Kuota kegiatan sudah penuh.');

        $this->assertDatabaseMissing('registrations', ['user_id' => $this->user->id]);
        Notification::assertNothingSent();
    });

    it('refuses an overlapping event until the participant confirms', function () {
        $event = registrationEvent();
        Registration::factory()->for(registrationEvent(['title' => 'Workshop Fotografi']))->for($this->user)->create();

        $this->actingAs($this->user)
            ->from(route('events.show', $event))
            ->post(route('events.registration.store', $event))
            ->assertRedirect(route('events.show', $event))
            ->assertSessionHas('error', 'Jadwal kegiatan ini bentrok dengan Workshop Fotografi.');

        $this->assertDatabaseMissing('registrations', ['event_id' => $event->id]);
        Notification::assertNothingSent();

        $this->actingAs($this->user)
            ->post(route('events.registration.store', $event), ['confirm_conflict' => '1'])
            ->assertRedirect(route('events.show', $event))
            ->assertSessionHas('success');

        $this->assertDatabaseHas('registrations', ['event_id' => $event->id, 'user_id' => $this->user->id]);
    });

    it('forbids organizers and admins', function (string $role) {
        $this->actingAs(User::factory()->{$role}()->create())
            ->post(route('events.registration.store', registrationEvent()))
            ->assertForbidden();

        $this->assertDatabaseEmpty('registrations');
        Notification::assertNothingSent();
    })->with(['organizer', 'admin']);
});

describe('destroy', function () {
    it('cancels the registration and returns back', function () {
        $event = registrationEvent();
        Registration::factory()->for($event)->for($this->user)->create();

        $this->actingAs($this->user)
            ->from(route('events.show', $event))
            ->delete(route('events.registration.destroy', $event))
            ->assertRedirect(route('events.show', $event))
            ->assertSessionHas('success', 'Pendaftaran dibatalkan.');

        $this->assertDatabaseEmpty('registrations');
        Notification::assertNothingSent();
    });

    it('returns back with the refusal and keeps the registration', function (array $attributes, string $message) {
        $event = registrationEvent($attributes);
        $registration = Registration::factory()->for($event)->for($this->user)->create();

        $this->actingAs($this->user)
            ->from(route('events.show', $event))
            ->delete(route('events.registration.destroy', $event))
            ->assertRedirect(route('events.show', $event))
            ->assertSessionHas('error', $message)
            ->assertSessionMissing('success');

        $this->assertModelExists($registration);
        Notification::assertNothingSent();
    })->with([
        'cancelled' => [['cancelled_at' => '2026-12-05 10:00:00'], 'Kegiatan ini dibatalkan oleh penyelenggara.'],
        'started' => [['starts_at' => '2026-12-06 09:00:00', 'ends_at' => '2026-12-06 12:00:00'], 'Kegiatan sudah dimulai, jadi pendaftaran tidak bisa dibatalkan.'],
    ]);

    it('never touches the registration of another user', function (string $actor) {
        $event = registrationEvent();
        $other = Registration::factory()->for($event)->create();

        $this->actingAs(User::factory()->{$actor}()->create())
            ->from(route('events.show', $event))
            ->delete(route('events.registration.destroy', $event))
            ->assertRedirect(route('events.show', $event))
            ->assertSessionHas('error', 'Anda belum terdaftar di kegiatan ini.');

        $this->assertModelExists($other);
        Notification::assertNothingSent();
    })->with(['student', 'organizer', 'admin']);
});

describe('access', function () {
    it('redirects guests to the login page', function (string $method, string $route) {
        $this->{$method}(route($route, registrationEvent()))->assertRedirect(route('login'));

        $this->assertDatabaseEmpty('registrations');
    })->with('registration actions');

    it('redirects unverified participants to the verification notice', function (string $method, string $route) {
        $this->actingAs(User::factory()->student()->unverified()->create())
            ->{$method}(route($route, registrationEvent()))
            ->assertRedirect(route('verification.notice'));

        $this->assertDatabaseEmpty('registrations');
    })->with('registration actions');

    it('does not accept GET', function (string $method, string $route) {
        $this->actingAs($this->user)
            ->get(route($route, registrationEvent()))
            ->assertMethodNotAllowed();
    })->with('registration actions');

    it('rejects a request without a CSRF token', function (string $method, string $route) {
        $event = registrationEvent();

        // Laravel skips the token check in the testing environment.
        $this->app['env'] = 'local';

        $this->actingAs($this->user)->{$method}(route($route, $event))->assertStatus(419);

        $this->assertDatabaseEmpty('registrations');
    })->with('registration actions');

    it('blocks the 11th request in a minute, registering and cancelling together', function () {
        $event = registrationEvent();
        $this->actingAs($this->user);

        foreach (range(1, 5) as $ignored) {
            $this->post(route('events.registration.store', $event))->assertRedirect();
            $this->delete(route('events.registration.destroy', $event))->assertRedirect();
        }

        $this->post(route('events.registration.store', $event))->assertTooManyRequests();

        $this->assertDatabaseEmpty('registrations');
    });
});

dataset('registration actions', [
    'store' => ['post', 'events.registration.store'],
    'destroy' => ['delete', 'events.registration.destroy'],
]);
