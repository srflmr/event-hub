<?php

use App\Models\User;
use Illuminate\Auth\Events\Verified;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Illuminate\Testing\TestResponse;
use Symfony\Component\Mailer\Exception\TransportException;

const VERIFICATION_SEND_FAILED = 'Email verifikasi belum terkirim. Coba kirim ulang beberapa saat lagi.';

/**
 * Build a signed verification link for the given user.
 */
function verificationLinkFor(User $user, ?Carbon $expiresAt = null): string
{
    return URL::temporarySignedRoute('verification.verify', $expiresAt ?? now()->addMinutes(60), [
        'id' => $user->getKey(),
        'hash' => sha1($user->getEmailForVerification()),
    ]);
}

/**
 * Submit a valid public participant registration.
 */
function registerParticipant(): TestResponse
{
    return test()->withSession(['register_captcha_phrase' => 'abc12'])
        ->from(route('register'))
        ->post(route('register'), [
            'name' => 'Budi Santoso',
            'email' => 'budi@example.com',
            'password' => 'kata-sandi-yang-panjang',
            'password_confirmation' => 'kata-sandi-yang-panjang',
            'captcha' => 'abc12',
        ]);
}

/**
 * Make every notification fail as if the mail server were unreachable.
 */
function failNotificationSending(): void
{
    Exceptions::fake();

    Notification::shouldReceive('send')
        ->once()
        ->andThrow(new TransportException('Connection to secret-smtp-host:2525 refused'));
}

it('sends the verification email after registration', function () {
    Notification::fake();

    registerParticipant()
        ->assertRedirect(route('verification.notice'))
        ->assertSessionHas('success', 'Akun berhasil dibuat. Cek email Anda untuk verifikasi.');

    $user = User::where('email', 'budi@example.com')->firstOrFail();

    Notification::assertSentTo($user, VerifyEmail::class);

    expect($user->hasVerifiedEmail())->toBeFalse();

    $this->assertAuthenticatedAs($user);
});

it('keeps the new account when the verification email cannot be sent', function () {
    failNotificationSending();

    registerParticipant()
        ->assertRedirect(route('verification.notice'))
        ->assertSessionHas('error', VERIFICATION_SEND_FAILED)
        ->assertSessionMissing('success');

    $user = User::where('email', 'budi@example.com')->firstOrFail();

    $this->assertAuthenticatedAs($user);

    $this->get(route('verification.notice'))
        ->assertOk()
        ->assertSee(VERIFICATION_SEND_FAILED)
        ->assertDontSee('secret-smtp-host')
        ->assertDontSee('TransportException');

    Exceptions::assertReported(TransportException::class);
});

it('shows the verification notice to unverified users', function () {
    $user = User::factory()->unverified()->create();

    $this->actingAs($user)
        ->get(route('verification.notice'))
        ->assertOk()
        ->assertViewIs('auth.verify-email')
        ->assertSee($user->email)
        ->assertSee('60 menit')
        ->assertSee(route('verification.send'));
});

it('redirects an unverified user to the notice after login', function () {
    $user = User::factory()->unverified()->create(['password' => 'kata-sandi-yang-panjang']);

    $this->post(route('login'), [
        'email' => $user->email,
        'password' => 'kata-sandi-yang-panjang',
    ])->assertRedirect(route('verification.notice'));

    $this->assertAuthenticatedAs($user);
});

it('completes a link opened before logging in', function () {
    $user = User::factory()->unverified()->create(['password' => 'kata-sandi-yang-panjang']);
    $link = verificationLinkFor($user);

    $this->get($link)->assertRedirect(route('login'));

    $this->post(route('login'), [
        'email' => $user->email,
        'password' => 'kata-sandi-yang-panjang',
    ])->assertRedirect($link);

    $this->get($link)->assertRedirect(route('home'));

    expect($user->fresh()->hasVerifiedEmail())->toBeTrue();
});

it('verifies the email with a valid signed link', function () {
    Event::fake([Verified::class]);

    $user = User::factory()->unverified()->create();

    $this->actingAs($user)
        ->get(verificationLinkFor($user))
        ->assertRedirect(route('home'))
        ->assertSessionHas('success', 'Email berhasil diverifikasi.');

    expect($user->fresh()->hasVerifiedEmail())->toBeTrue();

    Event::assertDispatched(Verified::class);
});

it('rejects an invalid verification link', function (string $case) {
    $user = User::factory()->unverified()->create();
    $other = User::factory()->unverified()->create();

    $link = match ($case) {
        'wrong hash' => URL::temporarySignedRoute('verification.verify', now()->addMinutes(60), [
            'id' => $user->getKey(),
            'hash' => sha1('someone-else@example.com'),
        ]),
        'another user' => verificationLinkFor($other),
        'unsigned' => route('verification.verify', [
            'id' => $user->getKey(),
            'hash' => sha1($user->getEmailForVerification()),
        ]),
        'expired' => verificationLinkFor($user, now()->subMinute()),
    };

    $this->actingAs($user)->get($link)->assertForbidden();

    expect($user->fresh()->hasVerifiedEmail())->toBeFalse()
        ->and($other->fresh()->hasVerifiedEmail())->toBeFalse();
})->with(['wrong hash', 'another user', 'unsigned', 'expired']);

it('resends the verification email', function () {
    Notification::fake();

    $user = User::factory()->unverified()->create();

    $this->actingAs($user)
        ->from(route('verification.notice'))
        ->post(route('verification.send'))
        ->assertRedirect(route('verification.notice'))
        ->assertSessionHas('success', 'Tautan verifikasi baru telah dikirim ke email Anda.');

    Notification::assertSentTo($user, VerifyEmail::class);
});

it('shows a generic error when resending fails', function () {
    failNotificationSending();

    $user = User::factory()->unverified()->create();

    $this->actingAs($user)
        ->from(route('verification.notice'))
        ->post(route('verification.send'))
        ->assertRedirect(route('verification.notice'))
        ->assertSessionHas('error', VERIFICATION_SEND_FAILED)
        ->assertSessionMissing('success');

    $this->get(route('verification.notice'))
        ->assertOk()
        ->assertSee(VERIFICATION_SEND_FAILED)
        ->assertDontSee('secret-smtp-host')
        ->assertDontSee('TransportException');

    $this->assertAuthenticatedAs($user);

    Exceptions::assertReported(TransportException::class);
});

it('limits resend requests to six per minute', function () {
    Notification::fake();

    $user = User::factory()->unverified()->create();

    foreach (range(1, 6) as $attempt) {
        $this->actingAs($user)->post(route('verification.send'))->assertRedirect();
    }

    $this->actingAs($user)->post(route('verification.send'))->assertTooManyRequests();

    Notification::assertSentToTimes($user, VerifyEmail::class, 6);
});

it('redirects verified users away from the notice and resend', function () {
    Notification::fake();

    $user = User::factory()->create();

    $this->actingAs($user)->get(route('verification.notice'))->assertRedirect(route('home'));
    $this->actingAs($user)->post(route('verification.send'))->assertRedirect(route('home'));

    Notification::assertNothingSent();
});

it('sends guests from the notice page to login', function () {
    $this->get(route('verification.notice'))->assertRedirect(route('login'));
    $this->post(route('verification.send'))->assertRedirect(route('login'));
});

it('builds an Indonesian verification email without the user name', function () {
    $user = User::factory()->unverified()->create(['name' => 'Zebulon Unik']);

    $mail = (new VerifyEmail)->toMail($user);
    $html = (string) $mail->render();

    expect($mail->subject)->toBe('Verifikasi alamat email Event Hub')
        ->and($mail->greeting)->toBe('Halo!')
        ->and($mail->actionText)->toBe('Verifikasi email')
        ->and($mail->actionUrl)->toContain('/email/verify/'.$user->getKey().'/')
        ->and($mail->outroLines)->toContain('Tautan ini berlaku selama 60 menit.')
        ->and($html)->toContain('Verifikasi email')
        ->and($html)->toContain('tidak berfungsi')
        ->and($html)->toContain('Hak cipta dilindungi.')
        ->and($html)->not->toContain('Zebulon')
        ->and($html)->not->toContain('Unik');
});
