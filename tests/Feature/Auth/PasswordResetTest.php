<?php

use App\Models\User;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Symfony\Component\Mailer\Exception\TransportException;

const RESET_LINK_MESSAGE = 'Jika email terdaftar, tautan atur ulang kata sandi telah dikirim.';
const OLD_PASSWORD = 'kata-sandi-yang-lama-sekali';
const NEW_PASSWORD = 'kata-sandi-yang-baru-sekali';

/**
 * Build a valid reset form submission for the given email and token.
 *
 * @return array<string, string>
 */
function resetPasswordForm(string $email, string $token, string $password = NEW_PASSWORD): array
{
    return [
        'token' => $token,
        'email' => $email,
        'password' => $password,
        'password_confirmation' => $password,
    ];
}

it('shows the forgot password page to guests', function () {
    $this->get(route('password.request'))
        ->assertOk()
        ->assertViewIs('auth.forgot-password')
        ->assertSee('Kirim tautan');
});

it('links to the forgot password page from the login page', function () {
    $this->get(route('login'))
        ->assertOk()
        ->assertSee('Lupa kata sandi?')
        ->assertSee(route('password.request'));
});

it('shows the reset password page with the token and email', function () {
    $this->get(route('password.reset', ['token' => 'token-abc', 'email' => 'budi@example.com']))
        ->assertOk()
        ->assertViewIs('auth.reset-password')
        ->assertSee('token-abc')
        ->assertSee('budi@example.com')
        ->assertSee('15 sampai 64 karakter.');
});

it('redirects logged-in users away from the password reset pages', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->get(route('password.request'))->assertRedirect(route('home'));
    $this->actingAs($user)->get(route('password.reset', ['token' => 'token-abc']))->assertRedirect(route('home'));
});

it('sends a reset link to a registered email', function () {
    Notification::fake();

    $user = User::factory()->create(['email' => 'budi@example.com']);

    $this->from(route('password.request'))
        ->post(route('password.email'), ['email' => ' Budi@Example.com '])
        ->assertRedirect(route('password.request'))
        ->assertSessionHas('success', RESET_LINK_MESSAGE);

    Notification::assertSentTo($user, ResetPassword::class);
});

it('shows the same message for an unknown email', function () {
    Notification::fake();

    $this->from(route('password.request'))
        ->post(route('password.email'), ['email' => 'tidak-ada@example.com'])
        ->assertRedirect(route('password.request'))
        ->assertSessionHas('success', RESET_LINK_MESSAGE)
        ->assertSessionHasNoErrors();

    Notification::assertNothingSent();
});

it('reports a sending failure and still shows the same message', function () {
    Exceptions::fake();

    Notification::shouldReceive('send')
        ->once()
        ->andThrow(new TransportException('Connection to secret-smtp-host:2525 refused'));

    User::factory()->create(['email' => 'budi@example.com']);

    $this->from(route('password.request'))
        ->post(route('password.email'), ['email' => 'budi@example.com'])
        ->assertRedirect(route('password.request'))
        ->assertSessionHas('success', RESET_LINK_MESSAGE)
        ->assertSessionMissing('error');

    $this->get(route('password.request'))
        ->assertSee(RESET_LINK_MESSAGE)
        ->assertDontSee('secret-smtp-host')
        ->assertDontSee('TransportException');

    Exceptions::assertReported(TransportException::class);
});

it('validates the forgot password form', function () {
    Notification::fake();

    $this->post(route('password.email'), ['email' => 'bukan-email'])
        ->assertSessionHasErrors('email');

    Notification::assertNothingSent();
});

it('limits reset link requests to three per minute', function () {
    Notification::fake();

    foreach (range(1, 3) as $attempt) {
        $this->post(route('password.email'), ['email' => "orang{$attempt}@example.com"])
            ->assertRedirect();
    }

    $this->post(route('password.email'), ['email' => 'orang4@example.com'])
        ->assertTooManyRequests();
});

it('resets the password with a valid token', function () {
    Event::fake([PasswordReset::class]);

    $user = User::factory()->unverified()->create(['password' => OLD_PASSWORD]);
    $oldRememberToken = $user->remember_token;
    $token = Password::createToken($user);

    $this->post(route('password.update'), resetPasswordForm($user->email, $token))
        ->assertRedirect(route('login'))
        ->assertSessionHas('success', 'Kata sandi berhasil diatur ulang. Silakan masuk.');

    $user->refresh();

    expect($user->remember_token)->not->toBe($oldRememberToken)
        ->and($user->hasVerifiedEmail())->toBeTrue();

    Event::assertDispatched(PasswordReset::class, fn (PasswordReset $event) => $event->user->is($user));

    $this->post(route('login'), ['email' => $user->email, 'password' => OLD_PASSWORD])
        ->assertSessionHasErrors('email');
    $this->assertGuest();

    $this->post(route('login'), ['email' => $user->email, 'password' => NEW_PASSWORD]);
    $this->assertAuthenticatedAs($user);
});

it('accepts the email typed in mixed case', function () {
    $user = User::factory()->create(['email' => 'budi@example.com', 'password' => OLD_PASSWORD]);
    $token = Password::createToken($user);

    $this->post(route('password.update'), resetPasswordForm(' Budi@Example.COM ', $token))
        ->assertRedirect(route('login'))
        ->assertSessionHasNoErrors();

    expect(Hash::check(NEW_PASSWORD, $user->refresh()->password))->toBeTrue();
});

it('rejects an invalid token and changes nothing', function () {
    $user = User::factory()->create(['password' => OLD_PASSWORD]);
    $original = $user->only(['password', 'remember_token']);
    Password::createToken($user);

    $this->from(route('password.reset', ['token' => 'token-salah']))
        ->post(route('password.update'), resetPasswordForm($user->email, 'token-salah'))
        ->assertRedirect(route('password.reset', ['token' => 'token-salah']))
        ->assertSessionHasErrors(['email' => __('passwords.token')]);

    expect(session()->getOldInput())->toBe(['email' => $user->email])
        ->and($user->refresh()->only(['password', 'remember_token']))->toBe($original);
});

it('shows the token message for an unknown email', function () {
    $user = User::factory()->create(['password' => OLD_PASSWORD]);
    $original = $user->only(['password', 'remember_token']);
    $token = Password::createToken($user);

    $this->post(route('password.update'), resetPasswordForm('tidak-ada@example.com', $token))
        ->assertSessionHasErrors(['email' => __('passwords.token')]);

    expect($user->refresh()->only(['password', 'remember_token']))->toBe($original);
});

it('rejects a password shorter than fifteen characters', function () {
    $user = User::factory()->create(['password' => OLD_PASSWORD]);
    $token = Password::createToken($user);

    $this->post(route('password.update'), resetPasswordForm($user->email, $token, 'pendek-sekali'))
        ->assertSessionHasErrors('password');

    expect(Hash::check(OLD_PASSWORD, $user->refresh()->password))->toBeTrue();
});

it('limits reset attempts to five per minute', function () {
    foreach (range(1, 5) as $attempt) {
        $this->post(route('password.update'), resetPasswordForm('budi@example.com', 'token-salah'))
            ->assertRedirect();
    }

    $this->post(route('password.update'), resetPasswordForm('budi@example.com', 'token-salah'))
        ->assertTooManyRequests();
});

it('builds the reset email in Indonesian without the user name', function () {
    $user = User::factory()->create(['name' => 'Siti Rahmawati', 'email' => 'siti@example.com']);

    $mail = (new ResetPassword('token-abc'))->toMail($user);

    expect($mail->subject)->toBe('Atur ulang kata sandi Event Hub')
        ->and($mail->greeting)->toBe('Halo!')
        ->and($mail->actionText)->toBe('Atur ulang kata sandi')
        ->and($mail->actionUrl)->toBe(route('password.reset', ['token' => 'token-abc', 'email' => 'siti@example.com']))
        ->and($mail->outroLines)->toContain('Tautan ini berlaku selama '.config('auth.passwords.users.expire').' menit.')
        ->and((string) $mail->render())->not->toContain('Siti Rahmawati');
});
