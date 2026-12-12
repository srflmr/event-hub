<?php

use App\Exceptions\AttendanceRefused;
use App\Models\Event;
use App\Models\Registration;
use App\Models\User;
use App\Services\AttendanceService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;

beforeEach(function () {
    Notification::fake();
    $this->travelTo(Carbon::parse('2026-12-06 10:00:00'));
    $this->service = app(AttendanceService::class);
});

/**
 * Create an ongoing event with an attendance code.
 */
function attendanceServiceEvent(array $attributes = []): Event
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

/**
 * Run the attendance action and return its refusal, or fail when nothing was refused.
 */
function attendanceRefusalOf(Closure $action): AttendanceRefused
{
    try {
        $action();
    } catch (AttendanceRefused $refusal) {
        Notification::assertNothingSent();

        return $refusal;
    }

    test()->fail('Expected the attendance action to be refused.');
}

it('records attendance with the current timestamp and returns the registration', function () {
    $event = attendanceServiceEvent();
    $registration = Registration::factory()->for($event)->create();

    $recorded = $this->service->recordWithCode($registration->user, $event, 'K7Q2PX');

    expect($recorded->is($registration))->toBeTrue()
        ->and($recorded->attended_at->format('Y-m-d H:i:s'))->toBe('2026-12-06 10:00:00')
        ->and($registration->fresh()->attended_at->format('Y-m-d H:i:s'))->toBe('2026-12-06 10:00:00');
    Notification::assertNothingSent();
});

it('uses a fresh copy of the event inside the transaction', function () {
    $event = attendanceServiceEvent(['attendance_code' => 'OLD123']);
    $registration = Registration::factory()->for($event)->create();

    Event::whereKey($event->id)->update(['attendance_code' => 'K7Q2PX']);

    $recorded = $this->service->recordWithCode($registration->user, $event, 'K7Q2PX');

    expect($recorded->attended_at)->not->toBeNull();
});

it('normalizes lowercase, spaces and punctuation before comparing', function (string $input) {
    $event = attendanceServiceEvent(['attendance_code' => 'K7Q2PX']);
    $registration = Registration::factory()->for($event)->create();

    $recorded = $this->service->recordWithCode($registration->user, $event, $input);

    expect($recorded->attended_at)->not->toBeNull();
})->with([
    'lowercase with dash' => ['k7q-2px'],
    'uppercase with space' => ['K7Q 2PX'],
    'canonical' => ['K7Q2PX'],
    'padded with spaces' => ['  k7q-2px  '],
]);

it('refuses when the user has no registered row', function (string $status) {
    $event = attendanceServiceEvent();
    $user = User::factory()->student()->create();
    $registration = null;

    if ($status === 'waitlisted') {
        $registration = Registration::factory()->for($event)->for($user)->create(['status' => 'waitlisted']);
    }

    $refusal = attendanceRefusalOf(fn () => $this->service->recordWithCode($user, $event, 'K7Q2PX'));

    expect($refusal->reason)->toBe('not_registered')
        ->and($refusal->getMessage())->toBe('Anda belum terdaftar di kegiatan ini.')
        ->and($registration?->fresh()->attended_at)->toBeNull();
})->with([
    'no registration' => ['none'],
    'waitlisted' => ['waitlisted'],
]);

it('refuses when the event is not ongoing', function (array $attributes) {
    $event = attendanceServiceEvent($attributes);
    $registration = Registration::factory()->for($event)->create();

    $refusal = attendanceRefusalOf(fn () => $this->service->recordWithCode($registration->user, $event, 'K7Q2PX'));

    expect($refusal->reason)->toBe('not_ongoing')
        ->and($refusal->getMessage())->toBe('Kode hadir hanya bisa dimasukkan selama kegiatan berlangsung.')
        ->and($registration->fresh()->attended_at)->toBeNull();
})->with([
    'before start' => [['starts_at' => '2026-12-06 10:00:01', 'ends_at' => '2026-12-06 12:00:00']],
    'after end' => [['starts_at' => '2026-12-06 08:00:00', 'ends_at' => '2026-12-06 10:00:00']],
    'cancelled' => [['cancelled_at' => '2026-12-06 09:30:00']],
]);

it('refuses when the organizer has not created an attendance code yet', function () {
    $event = attendanceServiceEvent(['attendance_code' => null]);
    $registration = Registration::factory()->for($event)->create();

    $refusal = attendanceRefusalOf(fn () => $this->service->recordWithCode($registration->user, $event, 'K7Q2PX'));

    expect($refusal->reason)->toBe('no_code')
        ->and($refusal->getMessage())->toBe('Panitia belum membuat kode hadir.')
        ->and($registration->fresh()->attended_at)->toBeNull();
});

it('refuses a second attempt after attendance was already recorded', function () {
    $event = attendanceServiceEvent();
    $registration = Registration::factory()->for($event)->create();

    $this->service->recordWithCode($registration->user, $event, 'K7Q2PX');

    $this->travel(5)->minutes();
    $refusal = attendanceRefusalOf(fn () => $this->service->recordWithCode($registration->user, $event, 'K7Q2PX'));

    expect($refusal->reason)->toBe('already_attended')
        ->and($refusal->getMessage())->toBe('Kehadiran Anda sudah tercatat.')
        ->and($registration->fresh()->attended_at->format('Y-m-d H:i:s'))->toBe('2026-12-06 10:00:00');
});

it('refuses a wrong or empty-after-normalization code', function (string $input) {
    $event = attendanceServiceEvent(['attendance_code' => 'K7Q2PX']);
    $registration = Registration::factory()->for($event)->create();

    $refusal = attendanceRefusalOf(fn () => $this->service->recordWithCode($registration->user, $event, $input));

    expect($refusal->reason)->toBe('wrong_code')
        ->and($refusal->getMessage())->toBe('Kode hadir salah.')
        ->and($registration->fresh()->attended_at)->toBeNull();
})->with([
    'different code' => ['AAAAAA'],
    'only punctuation' => ['---'],
]);
