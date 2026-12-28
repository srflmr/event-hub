<?php

use App\Models\Attendance;
use App\Models\Event;
use App\Models\Registration;
use App\Models\Review;
use App\Models\TeamMember;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Notification;
use Illuminate\Testing\TestResponse;

beforeEach(function () {
    Notification::fake();
    $this->travelTo('2026-12-01 08:00:00');
    $this->user = User::factory()->student()->create();
    $this->event = Event::factory()->create([
        'starts_at' => '2026-12-16 13:00:00',
        'ends_at' => '2026-12-16 16:00:00',
        'registration_closes_at' => '2026-12-15 23:59:00',
        'quota' => 2,
        'audience' => 'public',
        'format' => 'online',
        'location' => null,
        'online_url' => 'https://meet.example.com/abc',
        'review_period_days' => 7,
    ]);
});

/**
 * Send a request with a new token of the user.
 *
 * @param  array<string, mixed>  $data
 */
function asParticipant(User $user, string $method, string $path, array $data = [], array $scopes = ['participant']): TestResponse
{
    // Without this the test would keep the user of the request before.
    Auth::forgetGuards();

    return test()->withToken($user->createToken('Tes', $scopes, now()->addDay())->plainTextToken)->json($method, "/api/v1{$path}", $data);
}

/**
 * The endpoints that need a participant token, for the event of the test.
 *
 * @return list<array{string, string}>
 */
function participantEndpoints(): array
{
    return [
        ['GET', '/registrations'],
        ['POST', '/events/{event}/registration'], ['DELETE', '/events/{event}/registration'],
        ['POST', '/events/{event}/waitlist'], ['DELETE', '/events/{event}/waitlist'],
        ['POST', '/events/{event}/review'], ['PUT', '/events/{event}/review'], ['DELETE', '/events/{event}/review'],
    ];
}

it('refuses a request without a valid token', function (string $method, string $path) {
    $url = '/api/v1'.str_replace('{event}', (string) $this->event->id, $path);
    $expired = $this->user->createToken('Lama', ['participant'], now()->subMinute())->plainTextToken;
    $revoked = $this->user->createToken('Dicabut', ['participant'], now()->addDay());
    $revoked->accessToken->delete();

    $this->actingAs($this->user, 'web')->json($method, $url)->assertUnauthorized();
    Auth::forgetGuards();

    foreach ([null, '1|salah', $expired, $revoked->plainTextToken] as $token) {
        Auth::forgetGuards();
        $this->withHeader('Authorization', "Bearer {$token}")->json($method, $url)->assertUnauthorized()
            ->assertExactJson(['message' => 'Token tidak ada atau tidak berlaku.', 'code' => 'unauthenticated']);
    }
})->with(participantEndpoints());

it('refuses a token with another scope', function (string $method, string $path) {
    $path = str_replace('{event}', (string) $this->event->id, $path);

    foreach ([['manager'], ['admin'], ['*'], []] as $scopes) {
        asParticipant($this->user, $method, $path, scopes: $scopes)->assertForbidden()
            ->assertExactJson(['message' => 'Cakupan token ini tidak sesuai.', 'code' => 'wrong_scope']);
    }
})->with(participantEndpoints());

it('answers a token with another scope the same way whether the event exists or not', function (string $method, string $path) {
    $this->event->forceFill(['approved_at' => null])->save();

    foreach ([$this->event->id, 999999] as $id) {
        asParticipant($this->user, $method, str_replace('{event}', (string) $id, $path), scopes: ['manager'])->assertForbidden()
            ->assertExactJson(['message' => 'Cakupan token ini tidak sesuai.', 'code' => 'wrong_scope']);
    }
})->with(array_slice(participantEndpoints(), 1));

it('gives organizers and admins no access, whatever their token says', function (string $method, string $path) {
    $path = str_replace('{event}', (string) $this->event->id, $path);

    foreach ([$this->event->organizer, User::factory()->admin()->create()] as $user) {
        $status = asParticipant($user, $method, $path, ['rating' => 5])->status();
        expect($status)->toBe($method === 'DELETE' && ! str_ends_with($path, 'review') ? 404 : 403);
    }

    $this->assertDatabaseCount('registrations', 0);
})->with(participantEndpoints());

it('hides an event without approval, also from a member of its team', function (string $method, string $path) {
    $this->event->forceFill(['approved_at' => null])->save();
    TeamMember::factory()->accepted()->create(['organizer_id' => $this->event->organizer_id, 'member_id' => $this->user->id]);

    asParticipant($this->user, $method, str_replace('{event}', (string) $this->event->id, $path), ['rating' => 5])
        ->assertNotFound()->assertJsonPath('code', 'not_found');
})->with(array_slice(participantEndpoints(), 1));

it('registers and cancels', function () {
    asParticipant($this->user, 'POST', "/events/{$this->event->id}/registration")->assertCreated()
        ->assertJsonPath('data.event.id', $this->event->id)
        ->assertJsonPath('data.registration_status', 'registered')
        ->assertJsonPath('data.registered_at', '2026-12-01T08:00:00+07:00')
        ->assertJsonPath('data.online_url', 'https://meet.example.com/abc')
        ->assertJsonPath('data.waitlist_number', null);

    asParticipant($this->user, 'POST', "/events/{$this->event->id}/registration")->assertConflict()
        ->assertExactJson(['message' => 'Anda sudah terdaftar di kegiatan ini.', 'code' => 'already_registered']);

    asParticipant($this->user, 'DELETE', "/events/{$this->event->id}/registration")->assertNoContent();
    $this->assertDatabaseCount('registrations', 0);

    asParticipant($this->user, 'DELETE', "/events/{$this->event->id}/registration")->assertNotFound()
        ->assertJsonPath('code', 'not_registered');
});

it('refuses a registration with the message of the website and a code', function (Closure $change, int $status, string $code, string $message) {
    $change->call($this);

    asParticipant($this->user->fresh(), 'POST', "/events/{$this->event->id}/registration")->assertStatus($status)
        ->assertExactJson(['message' => $message, 'code' => $code]);
    $this->assertDatabaseMissing('registrations', ['user_id' => $this->user->id, 'event_id' => $this->event->id]);
})->with([
    'full' => [function () {
        Registration::factory()->count(2)->for($this->event)->create();
    }, 409, 'full', 'Kuota kegiatan sudah penuh.'],
    'full with a waitlist' => [function () {
        $this->event->update(['waitlist_status' => 'open']);
        Registration::factory()->count(2)->for($this->event)->create();
    }, 409, 'waitlist_available', 'Kuota kegiatan sudah penuh. Anda bisa ikut antrean.'],
    'cancelled' => [fn () => $this->event->forceFill(['cancelled_at' => now()])->save(), 409, 'cancelled', 'Kegiatan ini dibatalkan oleh penyelenggara.'],
    'closed' => [fn () => $this->travelTo('2026-12-16 08:00:00'), 409, 'closed', 'Pendaftaran sudah ditutup.'],
    'not eligible' => [fn () => $this->event->update(['audience' => 'staff']), 403, 'not_eligible', 'Kegiatan ini khusus dosen dan staf.'],
    'unverified' => [fn () => $this->user->forceFill(['email_verified_at' => null])->save(), 403, 'unverified', 'Verifikasi email Anda dulu untuk mendaftar kegiatan.'],
]);

it('registers for an overlapping event only with a confirmation', function () {
    $other = Event::factory()->create(['title' => 'Kelas Git', 'starts_at' => '2026-12-16 15:00:00', 'ends_at' => '2026-12-16 17:00:00']);
    Registration::factory()->for($other)->for($this->user)->create();
    $path = "/events/{$this->event->id}/registration";

    asParticipant($this->user, 'POST', $path)->assertConflict()
        ->assertExactJson(['message' => 'Jadwal kegiatan ini bentrok dengan Kelas Git.', 'code' => 'conflict']);
    asParticipant($this->user, 'POST', $path, ['confirm_conflict' => 'ya'])->assertUnprocessable();
    asParticipant($this->user, 'POST', $path, ['confirm_conflict' => true])->assertCreated();
});

it('cancels until one hour before the start', function () {
    Registration::factory()->for($this->event)->for($this->user)->create();
    $this->travelTo('2026-12-16 12:00:01');

    asParticipant($this->user, 'DELETE', "/events/{$this->event->id}/registration")->assertConflict()->assertJsonPath('code', 'too_late');
    $this->assertDatabaseCount('registrations', 1);
});

it('joins and leaves the waitlist', function () {
    $this->event->update(['waitlist_status' => 'open']);
    Registration::factory()->count(2)->for($this->event)->create();
    Registration::factory()->for($this->event)->create(['status' => 'waitlisted']);

    asParticipant($this->user, 'POST', "/events/{$this->event->id}/waitlist")->assertCreated()
        ->assertJsonPath('data.registration_status', 'waitlisted')
        ->assertJsonPath('data.waitlist_number', 2)
        ->assertJsonPath('data.registered_at', null)
        ->assertJsonPath('data.online_url', null);
    asParticipant($this->user, 'DELETE', "/events/{$this->event->id}/registration")->assertNotFound();
    asParticipant($this->user, 'DELETE', "/events/{$this->event->id}/waitlist")->assertNoContent();
    asParticipant($this->user, 'DELETE', "/events/{$this->event->id}/waitlist")->assertNotFound()->assertJsonPath('code', 'not_waitlisted');
});

it('lists the events of the participant, latest first', function () {
    $attended = Event::factory()->create(['title' => 'Selesai', 'starts_at' => '2026-11-28 09:00:00', 'ends_at' => '2026-11-28 12:00:00', 'online_url' => null]);
    $attendance = Attendance::factory()->for($attended)->for($this->user)->create(['attended_at' => '2026-11-28 09:10:00']);
    Review::factory()->for($attendance)->create(['rating' => 4, 'comment' => 'Bagus', 'is_anonymous' => true]);
    Registration::factory()->for($this->event)->for($this->user)->create();
    // Rows of others, which must not show up.
    Registration::factory()->for($this->event)->create();
    Review::factory()->for(Attendance::factory()->for($attended)->create())->create(['comment' => 'Milik orang lain']);
    Registration::factory()->create();

    $response = asParticipant($this->user, 'GET', '/registrations')->assertOk()
        ->assertJsonPath('data.*.event.id', [$this->event->id, $attended->id])
        ->assertJsonPath('data.0.registration_status', 'registered')
        ->assertJsonPath('data.0.attended_at', null)
        ->assertJsonPath('data.0.review', null)
        ->assertJsonPath('data.1.registration_status', null)
        ->assertJsonPath('data.1.attended_at', '2026-11-28T09:10:00+07:00')
        ->assertJsonPath('data.1.review.rating', 4)
        ->assertJsonPath('data.1.review.is_anonymous', true);

    expect($response->content())->not->toContain('Milik orang lain');
    asParticipant($this->user, 'GET', '/registrations?per_page=51')->assertUnprocessable();
});

it('hides the online link of a cancelled event', function () {
    Registration::factory()->for($this->event)->for($this->user)->create();
    $this->event->forceFill(['cancelled_at' => now()])->save();

    asParticipant($this->user, 'GET', '/registrations')->assertJsonPath('data.0.event.status', 'cancelled')->assertJsonPath('data.0.online_url', null);
});

it('creates, replaces and deletes a review', function () {
    Attendance::factory()->for($this->event)->for($this->user)->create();
    $this->travelTo('2026-12-16 17:00:00');
    $path = "/events/{$this->event->id}/review";

    asParticipant($this->user, 'POST', $path, ['rating' => 6])->assertUnprocessable()
        ->assertJsonPath('errors.rating', ['Kolom rating harus bernilai 1 sampai 5.']);
    asParticipant($this->user, 'POST', $path, ['rating' => 4, 'comment' => 'Bagus'])->assertCreated()
        ->assertExactJson(['data' => ['rating' => 4, 'comment' => 'Bagus', 'is_anonymous' => false, 'created_at' => '2026-12-16T17:00:00+07:00', 'updated_at' => '2026-12-16T17:00:00+07:00']]);
    asParticipant($this->user, 'POST', $path, ['rating' => 4])->assertConflict()->assertJsonPath('code', 'already_reviewed');
    asParticipant($this->user, 'PUT', $path, ['rating' => 5, 'is_anonymous' => true])->assertOk()
        ->assertJsonPath('data.rating', 5)->assertJsonPath('data.comment', null)->assertJsonPath('data.is_anonymous', true);
    asParticipant($this->user, 'DELETE', $path)->assertNoContent();
    asParticipant($this->user, 'DELETE', $path)->assertNotFound()->assertJsonPath('code', 'not_reviewed');
});

it('refuses a review outside the review period or without attendance', function (bool $attended, string $now, int $status, string $code) {
    if ($attended) {
        Attendance::factory()->for($this->event)->for($this->user)->create();
    }

    $this->travelTo($now);
    asParticipant($this->user, 'POST', "/events/{$this->event->id}/review", ['rating' => 5])->assertStatus($status)->assertJsonPath('code', $code);
})->with([
    [false, '2026-12-16 17:00:00', 403, 'not_attended'],
    [true, '2026-12-16 15:00:00', 409, 'not_started'],
    [true, '2026-12-24 00:00:00', 409, 'ended'],
]);

it('allows each token 60 requests to read and 20 to change data per minute', function () {
    $first = $this->user->createToken('Satu', ['participant'], now()->addDay())->plainTextToken;
    $second = $this->user->createToken('Dua', ['participant'], now()->addDay())->plainTextToken;
    $send = function (string $token, string $method, string $path): int {
        Auth::forgetGuards();

        return $this->withToken($token)->json($method, "/api/v1{$path}")->status();
    };

    foreach (range(1, 20) as $request) {
        expect($send($first, 'DELETE', "/events/{$this->event->id}/waitlist"))->toBe(404);
    }

    expect($send($first, 'DELETE', "/events/{$this->event->id}/waitlist"))->toBe(429)
        ->and($send($first, 'GET', '/registrations'))->toBe(200)
        ->and($send($second, 'DELETE', "/events/{$this->event->id}/waitlist"))->toBe(404);
});

it('counts requests with a wrong token per address', function () {
    foreach (range(1, 60) as $request) {
        Auth::forgetGuards();
        $this->withToken("1|salah{$request}")->getJson('/api/v1/registrations')->assertUnauthorized();
    }

    Auth::forgetGuards();
    $this->withToken('1|lain')->getJson('/api/v1/registrations')->assertTooManyRequests();
});
