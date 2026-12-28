<?php

use App\Models\Event;
use App\Models\LateAttendanceSubmission;
use App\Models\Registration;
use App\Models\TeamMember;
use App\Models\User;
use App\Notifications\EventReminder;
use App\Notifications\LateAttendanceReminder;
use App\Services\EventService;
use App\Services\ReminderService;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Facades\Notification;

beforeEach(function () {
    $this->travelTo('2026-12-01 08:00:00');
    $this->event = Event::factory()->create([
        'title' => 'Seminar Karier',
        'starts_at' => '2026-12-16 13:00:00',
        'ends_at' => '2026-12-16 16:00:00',
        'registration_closes_at' => '2026-12-16 12:59:00',
    ]);
    $this->registration = Registration::factory()->for($this->event)->create();
});

/**
 * Get the in-app messages of the reminders a user got, in order.
 *
 * @return list<string>
 */
function reminderMessages(User $user): array
{
    return $user->notifications()->where('type', EventReminder::class)->reorder('created_at')->get()
        ->map(fn (DatabaseNotification $notification) => $notification->data['message'])->all();
}

it('runs every minute', function () {
    $scheduled = collect(app(Schedule::class)->events())->first(fn ($event) => str_contains($event->command, 'reminders:send'));

    expect($scheduled?->expression)->toBe('* * * * *');
    $this->artisan('reminders:send')
        ->expectsOutput('Event reminders: 0')
        ->expectsOutput('Late attendance reminders: 0')
        ->assertSuccessful();
});

it('reminds a participant once 24 hours and once 1 hour before the start', function () {
    $service = app(ReminderService::class);

    $this->travelTo('2026-12-15 12:59:59');
    expect($service->remindParticipants())->toBe(0);

    $this->travelTo('2026-12-15 13:00:00');
    expect($service->remindParticipants())->toBe(1)->and($service->remindParticipants())->toBe(0);

    $this->travelTo('2026-12-16 11:59:59');
    expect($service->remindParticipants())->toBe(0);

    $this->travelTo('2026-12-16 12:00:00');
    expect($service->remindParticipants())->toBe(1)->and($service->remindParticipants())->toBe(0);

    expect(reminderMessages($this->registration->user))->toBe([
        'Pengingat: Seminar Karier dimulai besok',
        'Pengingat: Seminar Karier dimulai 1 jam lagi',
    ])->and($this->registration->fresh())
        ->reminded_24h_at->toDateTimeString()->toBe('2026-12-15 13:00:00')
        ->reminded_1h_at->toDateTimeString()->toBe('2026-12-16 12:00:00');
});

it('sends a late reminder that says when the event starts', function (string $now, array $messages) {
    $this->travelTo($now);
    app(ReminderService::class)->remindParticipants();

    expect(reminderMessages($this->registration->user))->toBe($messages);
})->with([
    'the evening before' => ['2026-12-15 23:59:59', ['Pengingat: Seminar Karier dimulai besok']],
    'the same day' => ['2026-12-16 03:00:00', ['Pengingat: Seminar Karier dimulai hari ini']],
    'just over an hour before' => ['2026-12-16 11:59:59', ['Pengingat: Seminar Karier dimulai hari ini']],
    'a minute late' => ['2026-12-16 12:01:00', ['Pengingat: Seminar Karier dimulai 1 jam lagi']],
    'half an hour before' => ['2026-12-16 12:30:00', ['Pengingat: Seminar Karier dimulai 30 menit lagi']],
    'seconds before' => ['2026-12-16 12:59:30', ['Pengingat: Seminar Karier dimulai 1 menit lagi']],
    'at the start' => ['2026-12-16 13:00:00', []],
]);

it('skips a reminder that was due before the participant registered', function (string $registeredAt, array $messages) {
    $registration = Registration::factory()->for($this->event)->create(['created_at' => $registeredAt]);

    foreach (['2026-12-15 13:00:00', '2026-12-16 11:00:00', '2026-12-16 12:00:00', '2026-12-16 12:40:00'] as $now) {
        if ($now >= $registeredAt) {
            $this->travelTo($now);
            app(ReminderService::class)->remindParticipants();
        }
    }

    expect(reminderMessages($registration->user))->toBe($messages);
})->with([
    'exactly 24 hours before' => ['2026-12-15 13:00:00', ['Pengingat: Seminar Karier dimulai besok', 'Pengingat: Seminar Karier dimulai 1 jam lagi']],
    'less than 24 hours before' => ['2026-12-15 13:00:01', ['Pengingat: Seminar Karier dimulai 1 jam lagi']],
    'less than 1 hour before' => ['2026-12-16 12:00:01', []],
]);

it('does not remind for other events or people', function (string $case) {
    Notification::fake();
    match ($case) {
        'waitlisted' => $this->registration->forceFill(['status' => 'waitlisted'])->save(),
        'cancelled event' => $this->event->forceFill(['cancelled_at' => now()])->save(),
        'not approved' => $this->event->forceFill(['approved_at' => null])->save(),
        'cancelled registration' => $this->registration->delete(),
    };

    $this->travelTo('2026-12-15 13:00:00');
    expect(app(ReminderService::class)->remindParticipants())->toBe(0);
    $this->travelTo('2026-12-16 12:00:00');
    expect(app(ReminderService::class)->remindParticipants())->toBe(0);
    Notification::assertNothingSent();
})->with(['waitlisted', 'cancelled event', 'not approved', 'cancelled registration']);

it('reminds again after the start changed', function (string $field, int $reminders) {
    $this->travelTo('2026-12-15 13:00:00');
    app(ReminderService::class)->remindParticipants();

    app(EventService::class)->update(User::factory()->admin()->create(), $this->event, $field === 'start'
        ? ['starts_at' => '2026-12-18 13:00:00', 'ends_at' => '2026-12-18 16:00:00']
        : ['quota' => 99]);
    $this->travelTo('2026-12-17 13:00:00');
    app(ReminderService::class)->remindParticipants();

    expect(reminderMessages($this->registration->user))->toHaveCount($reminders);
})->with([
    'the start' => ['start', 2],
    'another field' => ['quota', 1],
]);

it('sends the reminders of others when one fails, and tries that one again', function () {
    $other = Registration::factory()->for($this->event)->create();
    $this->travelTo('2026-12-15 13:00:00');
    $broken = $this->registration->user_id;
    Notification::shouldReceive('send')->andReturnUsing(function ($user) use (&$broken) {
        throw_if($user->id === $broken, new RuntimeException('Queue failed.'));
    });

    expect(app(ReminderService::class)->remindParticipants())->toBe(1)
        ->and($this->registration->fresh()->reminded_24h_at)->toBeNull()
        ->and($other->fresh()->reminded_24h_at)->not->toBeNull();

    $broken = null;
    expect(app(ReminderService::class)->remindParticipants())->toBe(1);
});

it('builds the reminder email', function (string $format, ?string $location, array $lines, array $missing) {
    $this->event->forceFill(['title' => 'Seminar [x](https://example.com)', 'format' => $format, 'location' => $location, 'online_url' => 'https://meet.example.com/rahasia'])->save();
    $this->travelTo('2026-12-15 13:00:00');

    $html = (string) (new EventReminder($this->event, 24))->toMail($this->registration->user)->render();

    expect($html)->toContain('Kegiatan berikut dimulai besok.', 'Rabu, 16 Desember 2026 13.00–16.00 WIB', 'sampai Rabu, 16 Desember 2026 12.00 WIB.', ...$lines)
        ->not->toContain('href="https://example.com"')
        ->not->toContain('https://meet.example.com/rahasia');

    foreach ($missing as $text) {
        expect($html)->not->toContain($text);
    }

    $this->travelTo('2026-12-16 12:00:01');
    expect((string) (new EventReminder($this->event, 1))->toMail($this->registration->user)->render())->not->toContain('Pendaftaran bisa dibatalkan');
})->with([
    'onsite' => ['offline', 'Aula *Utama*', ['Aula *Utama*'], ['Tautan kegiatan']],
    'online' => ['online', null, ['Online', 'Tautan kegiatan ada di halaman detail kegiatan.'], []],
]);

it('reminds the managers once, 24 hours before the review period ends', function () {
    Notification::fake();
    $this->event->forceFill(['review_period_days' => 7])->save();
    $member = TeamMember::factory()->for($this->event->organizer, 'organizer')->create(['accepted_at' => now()])->member;
    LateAttendanceSubmission::factory()->for($this->registration)->create();
    LateAttendanceSubmission::factory()->for(Registration::factory()->for($this->event)->create())->create();
    LateAttendanceSubmission::factory()->for(Registration::factory()->for($this->event)->create())->create(['status' => 'rejected']);
    $service = app(ReminderService::class);

    $this->travelTo('2026-12-22 23:59:58');
    expect($service->remindManagers())->toBe(0);

    $this->travelTo('2026-12-23 00:00:00');
    expect($service->remindManagers())->toBe(1)->and($service->remindManagers())->toBe(0);

    foreach ([$this->event->organizer, $member] as $manager) {
        Notification::assertSentToTimes($manager, LateAttendanceReminder::class, 1);
    }

    Notification::assertSentTo($member, function (LateAttendanceReminder $reminder) use ($member) {
        expect($reminder->toArray($member)['message'])->toBe('Pengajuan kehadiran susulan belum diputuskan: Seminar Karier')
            ->and((string) $reminder->toMail($member)->render())->toContain(
                'Ada 2 pengajuan kehadiran susulan yang belum diputuskan untuk kegiatan berikut.',
                'Putuskan sebelum masa ulasan berakhir pada Rabu, 23 Desember 2026 23.59 WIB.',
                route('manage.events.late-attendance', $this->event),
            );

        return true;
    });
    Notification::assertNotSentTo($this->registration->user, LateAttendanceReminder::class);
});

it('does not remind the managers when nothing waits or the review period ended', function (string $status, string $now) {
    Notification::fake();
    $this->event->forceFill(['review_period_days' => 7])->save();
    LateAttendanceSubmission::factory()->for($this->registration)->create(['status' => $status]);

    $this->travelTo($now);
    expect(app(ReminderService::class)->remindManagers())->toBe(0);
    Notification::assertNothingSent();
})->with([
    'decided' => ['approved', '2026-12-23 08:00:00'],
    'review period ended' => ['pending', '2026-12-24 00:00:00'],
]);

it('checks a reminder again when the queue was late', function (string $madeAt, string $sentAt, ?Closure $change, array $messages) {
    config(['queue.default' => 'database']);
    $this->travelTo($madeAt);
    expect(app(ReminderService::class)->remindParticipants())->toBe(1)
        ->and(reminderMessages($this->registration->user))->toBe([]);

    $change?->call($this);
    $this->travelTo($sentAt);
    $this->artisan('queue:work', ['--stop-when-empty' => true])->assertSuccessful();

    expect(reminderMessages($this->registration->user))->toBe($messages);
})->with([
    'the next day' => ['2026-12-15 13:00:00', '2026-12-16 08:00:00', null, ['Pengingat: Seminar Karier dimulai hari ini']],
    'when the last reminder takes over' => ['2026-12-15 13:00:00', '2026-12-16 12:00:00', null, []],
    '20 minutes before the start' => ['2026-12-16 12:00:00', '2026-12-16 12:40:00', null, ['Pengingat: Seminar Karier dimulai 20 menit lagi']],
    'after the start' => ['2026-12-16 12:00:00', '2026-12-16 13:00:00', null, []],
    'cancelled event' => ['2026-12-15 13:00:00', '2026-12-15 13:05:00', fn () => $this->event->forceFill(['cancelled_at' => now()])->save(), []],
    'new start' => ['2026-12-15 13:00:00', '2026-12-15 13:05:00', fn () => $this->event->forceFill(['starts_at' => '2026-12-16 14:00:00'])->save(), []],
    'cancelled registration' => ['2026-12-15 13:00:00', '2026-12-15 13:05:00', fn () => $this->registration->delete(), []],
]);

it('checks the reminder of the managers again when the queue was late', function (string $status, string $sentAt, int $reminders) {
    $this->event->forceFill(['review_period_days' => 7])->save();
    $submission = LateAttendanceSubmission::factory()->for($this->registration)->create();
    config(['queue.default' => 'database']);
    $this->travelTo('2026-12-23 00:00:00');
    expect(app(ReminderService::class)->remindManagers())->toBe(1);

    $submission->forceFill(['status' => $status])->save();
    $this->travelTo($sentAt);
    $this->artisan('queue:work', ['--stop-when-empty' => true])->assertSuccessful();

    expect($this->event->organizer->notifications()->where('type', LateAttendanceReminder::class)->count())->toBe($reminders);
})->with([
    'still waiting' => ['pending', '2026-12-23 08:00:00', 1],
    'decided' => ['approved', '2026-12-23 08:00:00', 0],
    'review period ended' => ['pending', '2026-12-24 00:00:00', 0],
]);
