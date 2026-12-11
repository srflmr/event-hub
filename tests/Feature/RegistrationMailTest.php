<?php

use App\Mail\RegistrationConfirmedMail;
use App\Models\Event;
use App\Models\User;
use App\Notifications\RegistrationReceived;
use App\Services\RegistrationService;
use Illuminate\Notifications\Events\NotificationSending;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

// These tests render emails, which needs views and routes, so they are not unit tests.

/**
 * Create an open event on 16 December 2026 at 13.00–16.00.
 */
function mailEvent(array $attributes = []): Event
{
    return Event::factory()->create([
        'title' => 'Seminar Karier',
        'format' => 'offline',
        'location' => 'Auditorium Utama',
        'online_url' => null,
        'audience' => 'public',
        'starts_at' => '2026-12-16 13:00:00',
        'ends_at' => '2026-12-16 16:00:00',
        'registration_closes_at' => '2026-12-15 23:59:00',
        ...$attributes,
    ]);
}

it('renders the confirmation email', function () {
    $event = mailEvent();
    $mail = new RegistrationConfirmedMail(User::factory()->make(['name' => 'Budi Santoso']), $event);

    $mail->assertHasSubject('Pendaftaran berhasil: Seminar Karier');
    $mail->assertSeeInOrderInHtml([
        'Halo Budi Santoso,',
        'Pendaftaran Anda berhasil untuk kegiatan berikut:',
        '<strong>Seminar Karier</strong>',
        'Rabu, 16 Desember 2026 13.00–16.00 WIB',
        'Auditorium Utama',
        '<a href="'.route('events.show', $event).'">Lihat kegiatan</a>',
        'Pendaftaran bisa dibatalkan sampai kegiatan dimulai lewat halaman Kegiatan saya.',
        'Event Hub',
    ], false);
    $mail->assertDontSeeInHtml('Tautan kegiatan ada di halaman detail kegiatan.');
});

it('mentions the online link without printing it', function (string $format, ?string $location, string $line) {
    $mail = new RegistrationConfirmedMail(User::factory()->make(), mailEvent([
        'format' => $format,
        'location' => $location,
        'online_url' => 'https://meet.example.com/rahasia-xyz',
    ]));

    $mail->assertSeeInHtml($line);
    $mail->assertSeeInHtml('Tautan kegiatan ada di halaman detail kegiatan.');
    $mail->assertDontSeeInHtml('meet.example.com');
})->with([
    'online' => ['online', null, 'Online'],
    'hybrid' => ['hybrid', 'Aula Barat', 'Aula Barat'],
]);

it('escapes user text in the confirmation email', function () {
    $script = '<script>alert(1)</script>';
    $mail = new RegistrationConfirmedMail(
        User::factory()->make(['name' => $script]),
        mailEvent(['title' => $script, 'location' => $script]),
    );

    expect(substr_count($mail->render(), '&lt;script&gt;alert(1)&lt;/script&gt;'))->toBe(3);
    $mail->assertDontSeeInHtml($script, false);
});

it('builds the organizer email with escaped user text and a link to the Pendaftar tab', function () {
    $event = mailEvent(['title' => 'Lomba [klik](https://jahat.example)']);
    $participant = User::factory()->make(['name' => '*Budi*']);

    $mail = (new RegistrationReceived($event, $participant))->toMail(new User);

    expect($mail->subject)->toBe('Pendaftar baru: Lomba [klik](https://jahat.example)')
        ->and($mail->greeting)->toBe('Halo!')
        ->and($mail->introLines)->toBe([
            'Ada peserta baru yang mendaftar kegiatan berikut.',
            '**Lomba \[klik\]\(https://jahat\.example\)**',
            'Pendaftar: \*Budi\*',
        ])
        ->and($mail->actionText)->toBe('Lihat pendaftar')
        ->and($mail->actionUrl)->toBe(route('manage.events.registrations', $event))
        ->and((string) $mail->render())->not->toContain('href="https://jahat.example"');
});

it('delivers both emails and both in-app messages after the transaction', function () {
    $this->travelTo('2026-12-06 10:00:00');
    $user = User::factory()->student()->create();
    $event = mailEvent();

    $outside = DB::transactionLevel();
    $levels = [];
    app('events')->listen(NotificationSending::class, function () use (&$levels) {
        $levels[] = DB::transactionLevel();
    });

    app(RegistrationService::class)->register($user, $event);

    $sent = Mail::mailer()->getSymfonyTransport()->messages()
        ->map(fn ($message) => [$message->getOriginalMessage()->getTo()[0]->getAddress(), $message->getOriginalMessage()->getSubject()])
        ->all();

    expect($levels)->toBe(array_fill(0, 4, $outside))
        ->and($sent)->toBe([
            [$user->email, 'Pendaftaran berhasil: Seminar Karier'],
            [$event->organizer->email, 'Pendaftar baru: Seminar Karier'],
        ])
        ->and($user->notifications()->sole()->data)->toBe(['event_id' => $event->id, 'message' => 'Pendaftaran berhasil: Seminar Karier'])
        ->and($event->organizer->notifications()->sole()->data)->toBe(['event_id' => $event->id, 'message' => 'Pendaftar baru: Seminar Karier']);
});
