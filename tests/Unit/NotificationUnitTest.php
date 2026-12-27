<?php

use App\Mail\RegistrationConfirmedMail;
use App\Models\Event;
use App\Models\User;
use App\Notifications\QueuedResetPassword;
use App\Notifications\QueuedVerifyEmail;
use App\Notifications\RegistrationConfirmed;
use App\Notifications\RegistrationReceived;
use App\Notifications\TeamInvitationDeclined;
use App\Notifications\TeamInvitationReceived;
use Illuminate\Contracts\Queue\ShouldQueue;

it('sends the verification email through the queue by mail', function () {
    $notification = new QueuedVerifyEmail;

    expect($notification)->toBeInstanceOf(ShouldQueue::class)
        ->and($notification->via(new stdClass))->toBe(['mail']);
});

it('sends the password reset email through the queue by mail', function () {
    $notification = new QueuedResetPassword('token-abc');

    expect($notification)->toBeInstanceOf(ShouldQueue::class)
        ->and($notification->via(new stdClass))->toBe(['mail']);
});

it('sends registration notifications through the queue by mail and in the app', function (string $class, string $message) {
    $event = (new Event)->forceFill(['id' => 7, 'title' => 'Seminar Karier']);
    $notification = $class === RegistrationConfirmed::class
        ? new RegistrationConfirmed($event)
        : new RegistrationReceived($event, new User);

    expect($notification)->toBeInstanceOf(ShouldQueue::class)
        ->and($notification->via(new stdClass))->toBe(['mail', 'database'])
        ->and($notification->toArray(new stdClass))->toBe(['event_id' => 7, 'message' => $message]);
})->with([
    'registration confirmed' => [RegistrationConfirmed::class, 'Pendaftaran berhasil: Seminar Karier'],
    'registration received' => [RegistrationReceived::class, 'Pendaftar baru: Seminar Karier'],
]);

it('sends team notifications through the queue by mail and in the app', function (string $class, string $message) {
    $notification = new $class((new User)->forceFill(['id' => 7, 'name' => 'Budi Santoso']));

    expect($notification)->toBeInstanceOf(ShouldQueue::class)
        ->and($notification->via(new stdClass))->toBe(['mail', 'database'])
        ->and($notification->toArray(new stdClass)['message'])->toBe($message);
})->with([
    'invitation received' => [TeamInvitationReceived::class, 'Undangan Anggota tim: Budi Santoso'],
    'invitation declined' => [TeamInvitationDeclined::class, 'Undangan ditolak: Budi Santoso'],
]);

it('addresses the confirmation email to the participant', function () {
    $event = (new Event)->forceFill(['title' => 'Seminar Karier']);
    $user = (new User)->forceFill(['name' => 'Budi Santoso', 'email' => 'budi@example.com']);

    $mail = (new RegistrationConfirmed($event))->toMail($user);

    expect($mail)->toBeInstanceOf(RegistrationConfirmedMail::class)
        ->and($mail->recipient)->toBe($user)
        ->and($mail->event)->toBe($event)
        ->and($mail->hasTo('budi@example.com'))->toBeTrue()
        ->and($mail->envelope()->subject)->toBe('Pendaftaran berhasil: Seminar Karier');
});
