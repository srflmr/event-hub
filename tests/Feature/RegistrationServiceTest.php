<?php

use App\Exceptions\RegistrationRefused;
use App\Models\Event;
use App\Models\Registration;
use App\Models\Review;
use App\Models\User;
use App\Notifications\RegistrationConfirmed;
use App\Notifications\RegistrationReceived;
use App\Services\RegistrationService;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Database\Events\TransactionBeginning;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

beforeEach(function () {
    Notification::fake();
    $this->travelTo(Carbon::parse('2026-12-06 10:00:00'));
    $this->service = app(RegistrationService::class);
});

/**
 * Create an event open for registration, on 16 December 2026 at 13.00–16.00.
 */
function serviceEvent(array $attributes = []): Event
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

/**
 * Run the action and return its refusal, or fail when nothing was refused.
 *
 * No refusal may notify anyone, so that is checked here for all of them.
 */
function refusalOf(Closure $action): RegistrationRefused
{
    try {
        $action();
    } catch (RegistrationRefused $refusal) {
        Notification::assertNothingSent();

        return $refusal;
    }

    test()->fail('Expected the action to be refused.');
}

describe('register', function () {
    it('registers the participant', function () {
        $user = User::factory()->student()->create();
        $event = serviceEvent();

        $registration = $this->service->register($user, $event);

        expect($registration)->toBeInstanceOf(Registration::class);
        $this->assertDatabaseCount('registrations', 1);
        $this->assertDatabaseHas('registrations', [
            'id' => $registration->id,
            'event_id' => $event->id,
            'user_id' => $user->id,
            'status' => 'registered',
        ]);
    });

    it('notifies the participant and the organizer', function () {
        $user = User::factory()->student()->create();
        $event = serviceEvent();

        $this->service->register($user, $event);

        Notification::assertCount(2);
        Notification::assertSentTo($user, fn (RegistrationConfirmed $notification) => $notification->event->is($event));
        Notification::assertSentTo($event->organizer, fn (RegistrationReceived $notification) => $notification->event->is($event)
            && $notification->participant->is($user));
    });

    it('refuses based on the event or the account', function (string $actor, array $userAttributes, array $eventAttributes, string $reason, string $message) {
        $user = User::factory()->{$actor}()->create($userAttributes);
        $event = serviceEvent($eventAttributes);

        $refusal = refusalOf(fn () => $this->service->register($user, $event));

        expect($refusal->reason)->toBe($reason)
            ->and($refusal->getMessage())->toBe($message);
        $this->assertDatabaseEmpty('registrations');
    })->with([
        'cancelled' => ['student', [], ['cancelled_at' => '2026-12-05 10:00:00'], 'cancelled', 'Kegiatan ini dibatalkan oleh penyelenggara.'],
        'deadline passed' => ['student', [], ['registration_closes_at' => '2026-12-06 09:59:00'], 'closed', 'Pendaftaran sudah ditutup.'],
        'event started' => ['student', [], ['starts_at' => '2026-12-06 09:00:00', 'ends_at' => '2026-12-06 12:00:00', 'registration_closes_at' => '2026-12-06 11:00:00'], 'closed', 'Pendaftaran sudah ditutup.'],
        'organizer' => ['organizer', [], [], 'not_participant', 'Akun penyelenggara dan admin tidak bisa mendaftar kegiatan.'],
        'admin' => ['admin', [], [], 'not_participant', 'Akun penyelenggara dan admin tidak bisa mendaftar kegiatan.'],
        'unverified' => ['student', ['email_verified_at' => null], [], 'unverified', 'Verifikasi email Anda dulu untuk mendaftar kegiatan.'],
        'staff at a students event' => ['staff', [], ['audience' => 'students'], 'not_eligible', 'Kegiatan ini khusus mahasiswa.'],
        'student at a staff event' => ['student', [], ['audience' => 'staff'], 'not_eligible', 'Kegiatan ini khusus dosen dan staf.'],
        'public at a staff event' => ['publicParticipant', [], ['audience' => 'staff'], 'not_eligible', 'Kegiatan ini khusus dosen dan staf.'],
        'public at a campus event' => ['publicParticipant', [], ['audience' => 'campus'], 'not_eligible', 'Kegiatan ini khusus warga kampus.'],
        'deactivated at a public event' => ['student', ['deactivated_at' => '2026-12-05 10:00:00'], [], 'not_eligible', 'Akun Anda tidak bisa mendaftar kegiatan ini.'],
    ]);

    it('refuses a second registration whatever the status of the first', function (string $status, string $reason, string $message) {
        $user = User::factory()->student()->create();
        $event = serviceEvent();
        Registration::factory()->for($event)->for($user)->create(['status' => $status]);

        $refusal = refusalOf(fn () => $this->service->register($user, $event));

        expect($refusal->reason)->toBe($reason)
            ->and($refusal->getMessage())->toBe($message);
        $this->assertDatabaseCount('registrations', 1);
    })->with([
        'registered' => ['registered', 'already_registered', 'Anda sudah terdaftar di kegiatan ini.'],
        'waitlisted' => ['waitlisted', 'already_waitlisted', 'Anda sudah berada di antrean kegiatan ini.'],
    ]);

    it('refuses when another request registers the user first', function () {
        $user = User::factory()->student()->create();
        $event = serviceEvent();

        // Insert the competing row after the first check, just before the save.
        Registration::creating(function () use ($user, $event) {
            DB::table('registrations')->insert([
                'event_id' => $event->id,
                'user_id' => $user->id,
                'status' => 'registered',
            ]);
        });

        $refusal = refusalOf(fn () => $this->service->register($user, $event));

        expect($refusal->reason)->toBe('already_registered');
    });

    it('rechecks the event under the lock', function (array $changes, string $reason) {
        $user = User::factory()->student()->create();
        $event = serviceEvent();

        // Change only the row, so the model in memory is stale.
        DB::table('events')->where('id', $event->id)->update($changes);

        $refusal = refusalOf(fn () => $this->service->register($user, $event));

        expect($event->registrationOpen())->toBeTrue()
            ->and($refusal->reason)->toBe($reason);
        $this->assertDatabaseEmpty('registrations');
    })->with([
        'cancelled meanwhile' => [['cancelled_at' => '2026-12-06 09:59:00'], 'cancelled'],
        'deadline moved to the past' => [['registration_closes_at' => '2026-12-06 09:59:00'], 'closed'],
    ]);

    it('tells a double submit for the last seat that the user is registered', function () {
        $user = User::factory()->student()->create();
        $event = serviceEvent(['quota' => 1]);

        // Insert the first click's row after the first check, just before the locks.
        app('events')->listen(TransactionBeginning::class, function () use ($user, $event) {
            DB::table('registrations')->insert([
                'event_id' => $event->id,
                'user_id' => $user->id,
                'status' => 'registered',
            ]);
        });

        $refusal = refusalOf(fn () => $this->service->register($user, $event));

        expect($refusal->reason)->toBe('already_registered');
    });

    it('locks the user before the event', function () {
        $user = User::factory()->student()->create();
        $event = serviceEvent();
        $locks = [];

        DB::listen(function (QueryExecuted $query) use (&$locks) {
            if (preg_match('/from `(\w+)`.* for update$/', $query->sql, $matches)) {
                $locks[] = $matches[1];
            }
        });

        $this->service->register($user, $event);

        expect($locks)->toBe(['users', 'events']);
    });

    it('refuses when registered participants fill the quota', function () {
        $user = User::factory()->student()->create();
        $event = serviceEvent(['quota' => 2]);
        Registration::factory()->count(2)->for($event)->create();

        $refusal = refusalOf(fn () => $this->service->register($user, $event));

        expect($refusal->reason)->toBe('full')
            ->and($refusal->getMessage())->toBe('Kuota kegiatan sudah penuh.');
        $this->assertDatabaseCount('registrations', 2);
    });

    it('does not count waitlisted participants toward the quota', function () {
        $user = User::factory()->student()->create();
        $event = serviceEvent(['quota' => 2]);
        Registration::factory()->for($event)->create();
        Registration::factory()->count(2)->for($event)->create(['status' => 'waitlisted']);

        expect($this->service->register($user, $event)->status)->toBe('registered');
    });

    it('refuses an event that overlaps another one of the user without a confirmation', function (string $status) {
        $user = User::factory()->student()->create();
        $event = serviceEvent();
        $other = serviceEvent(['title' => 'Workshop Fotografi', 'starts_at' => '2026-12-16 15:00:00', 'ends_at' => '2026-12-16 18:00:00']);
        Registration::factory()->for($other)->for($user)->create(['status' => $status]);

        $refusal = refusalOf(fn () => $this->service->register($user, $event));

        expect($refusal->reason)->toBe('conflict')
            ->and($refusal->getMessage())->toBe('Jadwal kegiatan ini bentrok dengan Workshop Fotografi.');
        $this->assertDatabaseCount('registrations', 1);
        $this->assertDatabaseMissing('registrations', ['event_id' => $event->id]);
    })->with(['registered', 'waitlisted']);

    it('registers for an overlapping event after a confirmation', function () {
        $user = User::factory()->student()->create();
        $event = serviceEvent();
        Registration::factory()->for(serviceEvent())->for($user)->create();

        expect($this->service->register($user, $event, confirmConflict: true)->event_id)->toBe($event->id);
        $this->assertDatabaseCount('registrations', 2);
    });

    it('still refuses a full event after a confirmation', function () {
        $user = User::factory()->student()->create();
        $event = serviceEvent(['quota' => 1]);
        Registration::factory()->for($event)->create();
        Registration::factory()->for(serviceEvent())->for($user)->create();

        expect(refusalOf(fn () => $this->service->register($user, $event, confirmConflict: true))->reason)->toBe('full');
    });

    it('allows another event that does not conflict', function (array $attributes) {
        $user = User::factory()->student()->create();
        $event = serviceEvent();
        Registration::factory()->for(serviceEvent($attributes))->for($user)->create();

        expect($this->service->register($user, $event)->event_id)->toBe($event->id);
        $this->assertDatabaseCount('registrations', 2);
    })->with([
        'cancelled' => [['cancelled_at' => '2026-12-05 10:00:00']],
        'ends exactly at the start' => [['starts_at' => '2026-12-16 10:00:00', 'ends_at' => '2026-12-16 13:00:00']],
        'starts exactly at the end' => [['starts_at' => '2026-12-16 16:00:00', 'ends_at' => '2026-12-16 18:00:00']],
    ]);
});

describe('cancel', function () {
    it('notifies nobody', function () {
        $registration = Registration::factory()->for(serviceEvent())->create();

        $this->service->cancel($registration->user, $registration->event);

        $this->assertModelMissing($registration);
        Notification::assertNothingSent();
    });

    it('deletes the registration and allows registering again', function () {
        $user = User::factory()->student()->create();
        $event = serviceEvent();
        $other = Registration::factory()->for($event)->create();
        $this->service->register($user, $event);

        $this->service->cancel($user, $event);

        $this->assertDatabaseMissing('registrations', ['user_id' => $user->id]);
        $this->assertModelExists($other);

        $this->service->register($user, $event);

        $this->assertDatabaseHas('registrations', ['event_id' => $event->id, 'user_id' => $user->id, 'status' => 'registered']);
    });

    it('deletes the attendance and the review of an event that was moved to a later date', function () {
        $event = serviceEvent();
        $registration = Registration::factory()->for($event)->attended()->create();
        $review = Review::factory()->for($registration->findAttendance())->create();
        $other = Registration::factory()->for($event)->attended()->create();

        $this->service->cancel($registration->user, $event);

        $this->assertModelMissing($review);
        expect($registration->findAttendance())->toBeNull()
            ->and($other->findAttendance())->not->toBeNull();
    });

    it('refuses when the user is not registered', function () {
        $event = serviceEvent();
        Registration::factory()->for($event)->create();

        $refusal = refusalOf(fn () => $this->service->cancel(User::factory()->student()->create(), $event));

        expect($refusal->reason)->toBe('not_registered')
            ->and($refusal->getMessage())->toBe('Anda belum terdaftar di kegiatan ini.');
        $this->assertDatabaseCount('registrations', 1);
    });

    it('cancels until exactly one hour before the start', function () {
        $registration = Registration::factory()->for(serviceEvent(['starts_at' => '2026-12-06 11:00:00', 'ends_at' => '2026-12-06 12:00:00']))->create();

        $this->service->cancel($registration->user, $registration->event);

        $this->assertModelMissing($registration);
    });

    it('refuses when the event was cancelled or starts within an hour', function (array $attributes, string $reason, string $message) {
        $registration = Registration::factory()->for(serviceEvent($attributes))->create();

        $refusal = refusalOf(fn () => $this->service->cancel($registration->user, $registration->event));

        expect($refusal->reason)->toBe($reason)
            ->and($refusal->getMessage())->toBe($message);
        $this->assertModelExists($registration);
    })->with([
        'cancelled' => [['cancelled_at' => '2026-12-05 10:00:00'], 'cancelled', 'Kegiatan ini dibatalkan oleh penyelenggara.'],
        '59 minutes before the start' => [['starts_at' => '2026-12-06 10:59:00', 'ends_at' => '2026-12-06 12:00:00'], 'too_late', 'Batas pembatalan sudah lewat.'],
        'finished' => [['starts_at' => '2026-12-05 10:00:00', 'ends_at' => '2026-12-05 12:00:00'], 'too_late', 'Batas pembatalan sudah lewat.'],
    ]);
});

describe('conflictsFor', function () {
    it('returns every overlapping event, earliest first', function () {
        $user = User::factory()->student()->create();
        $later = serviceEvent(['starts_at' => '2026-12-16 15:00:00', 'ends_at' => '2026-12-16 17:00:00']);
        $earliest = serviceEvent(['starts_at' => '2026-12-16 12:00:00', 'ends_at' => '2026-12-16 14:00:00']);
        Registration::factory()->for($later)->for($user)->create();
        Registration::factory()->for($earliest)->for($user)->create();

        expect($this->service->conflictsFor($user, serviceEvent())->modelKeys())->toBe([$earliest->id, $later->id]);
    });

    it('returns nothing without an overlapping registration of the user', function () {
        // Another participant's registration at the same time must not count.
        Registration::factory()->for(serviceEvent())->create();

        expect($this->service->conflictsFor(User::factory()->student()->create(), serviceEvent()))->toBeEmpty();
    });

    it('ignores the event itself', function () {
        $registration = Registration::factory()->for(serviceEvent())->create();

        expect($this->service->conflictsFor($registration->user, $registration->event))->toBeEmpty();
    });
});

it('gives the same eligibility as the eligibleFor scope', function (string $audience, string $actor, array $attributes) {
    $user = User::factory()->{$actor}()->create($attributes);
    $event = serviceEvent(['audience' => $audience]);

    expect($user->isEligibleFor($event))
        ->toBe(User::query()->eligibleFor($event)->whereKey($user->id)->exists());
})->with(['public', 'campus', 'staff', 'students'])->with([
    'student' => ['student', []],
    'staff' => ['staff', []],
    'public participant' => ['publicParticipant', []],
    'organizer' => ['organizer', []],
    'unverified participant' => ['student', ['email_verified_at' => null]],
    'deactivated participant' => ['student', ['deactivated_at' => '2026-12-05 10:00:00']],
]);

describe('actionFor', function () {
    it('returns the state of the visitor', function (string $state, ?string $actor, array $userAttributes, array $eventAttributes) {
        $user = $actor === null ? null : User::factory()->{$actor}()->create($userAttributes);

        expect($this->service->actionFor($user, serviceEvent($eventAttributes)))->toEqual([
            'state' => $state,
            'registration' => null,
            'conflicts' => new Collection,
            'seatsLeft' => 20,
            'lateSubmission' => null,
            'review' => null,
            'walkIn' => false,
            'waitlistNumber' => null,
        ]);
    })->with([
        'cancelled' => ['cancelled', 'student', [], ['cancelled_at' => '2026-12-05 10:00:00']],
        'closed' => ['closed', 'student', [], ['registration_closes_at' => '2026-12-06 09:59:00']],
        'guest' => ['guest', null, [], []],
        'organizer' => ['not_participant', 'organizer', [], []],
        'admin' => ['not_participant', 'admin', [], []],
        'unverified' => ['unverified', 'student', ['email_verified_at' => null], []],
        'not eligible' => ['not_eligible', 'staff', [], ['audience' => 'students']],
        'open' => ['open', 'student', [], []],
        'cancelled before closed' => ['cancelled', null, [], ['cancelled_at' => '2026-12-05 10:00:00', 'registration_closes_at' => '2026-12-06 09:59:00']],
        'closed before guest' => ['closed', null, [], ['registration_closes_at' => '2026-12-06 09:59:00']],
        'closed before not participant' => ['closed', 'organizer', [], ['registration_closes_at' => '2026-12-06 09:59:00']],
        'not participant before unverified' => ['not_participant', 'organizer', ['email_verified_at' => null], []],
        'unverified before not eligible' => ['unverified', 'staff', ['email_verified_at' => null], ['audience' => 'students']],
    ]);

    it('returns the state of a registered participant', function (string $state, array $eventAttributes, ?string $attendedAt = null, bool $reviewed = false) {
        $registration = Registration::factory()
            ->for(serviceEvent($eventAttributes))
            ->when($attendedAt !== null, fn ($factory) => $factory->attended($attendedAt))
            ->create();

        if ($reviewed) {
            Review::factory()->for($registration->findAttendance())->create();
        }

        $action = $this->service->actionFor($registration->user, $registration->event);

        expect($action['state'])->toBe($state)
            ->and($action['registration']->is($registration))->toBeTrue();
    })->with([
        'before the start' => ['registered', []],
        'registered before closed' => ['registered', ['registration_closes_at' => '2026-12-06 09:59:00']],
        'registered before full' => ['registered', ['quota' => 1]],
        'at the start' => ['attendance_open', ['starts_at' => '2026-12-06 10:00:00', 'ends_at' => '2026-12-06 12:00:00']],
        'attended while ongoing' => ['attended', ['starts_at' => '2026-12-06 10:00:00', 'ends_at' => '2026-12-06 12:00:00'], '2026-12-06 10:05:00'],
        'attended after finish' => ['review_open', ['starts_at' => '2026-12-05 10:00:00', 'ends_at' => '2026-12-05 12:00:00'], '2026-12-05 10:05:00'],
        'review open' => ['review_open', ['starts_at' => '2026-11-30 10:00:00', 'ends_at' => '2026-11-30 12:00:00', 'review_period_days' => 7], '2026-11-30 10:05:00'],
        'reviewed while open' => ['reviewed', ['starts_at' => '2026-11-30 10:00:00', 'ends_at' => '2026-11-30 12:00:00', 'review_period_days' => 7], '2026-11-30 10:05:00', true],
        'review closed' => ['review_closed', ['starts_at' => '2026-11-20 10:00:00', 'ends_at' => '2026-11-20 12:00:00', 'review_period_days' => 7], '2026-11-20 10:05:00'],
        'reviewed after close' => ['reviewed', ['starts_at' => '2026-11-20 10:00:00', 'ends_at' => '2026-11-20 12:00:00', 'review_period_days' => 7], '2026-11-20 10:05:00', true],
        'finished' => ['not_attended', ['starts_at' => '2026-12-05 10:00:00', 'ends_at' => '2026-12-05 12:00:00']],
        'cancelled before registered' => ['cancelled', ['cancelled_at' => '2026-12-05 10:00:00']],
    ]);

    it('returns the conflicting events', function () {
        $user = User::factory()->student()->create();
        $other = serviceEvent();
        Registration::factory()->for($other)->for($user)->create();

        $action = $this->service->actionFor($user, serviceEvent());

        expect($action['state'])->toBe('conflict')
            ->and($action['conflicts']->modelKeys())->toBe([$other->id]);
    });

    it('checks eligibility before the quota and the quota before a conflict', function (string $audience, string $state) {
        $user = User::factory()->staff()->create();
        Registration::factory()->for(serviceEvent())->for($user)->create();
        $event = serviceEvent(['quota' => 1, 'audience' => $audience]);
        Registration::factory()->for($event)->create();

        $action = $this->service->actionFor($user, $event);

        expect($action['state'])->toBe($state)
            ->and($action['conflicts'])->toBeEmpty();
    })->with([
        'not eligible before full' => ['students', 'not_eligible'],
        'full before conflict' => ['public', 'full'],
    ]);

    it('counts the seats left without waitlisted rows and never below zero', function (int $quota, int $seatsLeft) {
        $event = serviceEvent(['quota' => $quota]);
        Registration::factory()->count(2)->for($event)->create();
        Registration::factory()->for($event)->create(['status' => 'waitlisted']);

        expect($this->service->actionFor(null, $event)['seatsLeft'])->toBe($seatsLeft);
    })->with([
        'seats left' => [5, 3],
        'full' => [2, 0],
        'over the quota' => [1, 0],
    ]);

    it('uses one query each for the registration, the attendance, the seats and the conflict', function () {
        $user = User::factory()->student()->create();
        $event = serviceEvent();

        $this->expectsDatabaseQueryCount(4);

        $this->service->actionFor($user, $event);
    });
});
