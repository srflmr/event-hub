<?php

use App\Models\User;
use App\Notifications\QueuedResetPassword;
use App\Notifications\TeamInvitationDeclined;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;

const INACTIVE_ACCOUNT_PASSWORD = 'kata-sandi-akun-nonaktif';

beforeEach(function () {
    $this->user = User::factory()->create(['password' => INACTIVE_ACCOUNT_PASSWORD, 'deactivated_at' => now()]);
});

it('refuses a login with the correct password and says why', function () {
    $this->from(route('login'))
        ->post(route('login'), ['email' => $this->user->email, 'password' => INACTIVE_ACCOUNT_PASSWORD, 'remember' => '1'])
        ->assertRedirect(route('login'))
        ->assertSessionHasErrors(['email' => 'Akun Anda dinonaktifkan. Hubungi Bagian Kemahasiswaan untuk mengaktifkannya lagi.']);

    $this->assertGuest();
});

it('does not tell someone with a wrong password that the account is deactivated', function () {
    $this->post(route('login'), ['email' => $this->user->email, 'password' => 'salah-kata-sandi'])
        ->assertSessionHasErrors(['email' => __('auth.failed')]);
});

it('logs out an account that is deactivated during its session', function (string $url) {
    $this->actingAs($this->user)
        ->withSession(['draft' => 'kept only for this session'])
        ->get($url)
        ->assertRedirect(route('login'))
        ->assertSessionHas('error', 'Akun Anda dinonaktifkan. Hubungi Bagian Kemahasiswaan untuk mengaktifkannya lagi.')
        ->assertSessionMissing('draft');

    $this->assertGuest();
})->with(['a page that needs a login' => '/profile', 'a public page' => '/']);

it('sends no reset link and answers the same as for an active account', function () {
    Notification::fake();

    $this->post(route('password.email'), ['email' => $this->user->email])
        ->assertSessionHas('success', 'Tautan untuk membuat kata sandi baru dikirim ke email Anda.');

    Notification::assertNothingSent();
    expect(DB::table('password_reset_tokens')->count())->toBe(0);
});

it('refuses a reset link that was sent before the deactivation', function () {
    $this->post(route('password.update'), [
        'token' => Password::createToken($this->user),
        'email' => $this->user->email,
        'password' => INACTIVE_ACCOUNT_PASSWORD.'-baru',
        'password_confirmation' => INACTIVE_ACCOUNT_PASSWORD.'-baru',
    ])->assertSessionHasErrors(['email' => __('passwords.token')]);

    expect(Hash::check(INACTIVE_ACCOUNT_PASSWORD, $this->user->fresh()->password))->toBeTrue();
});

it('sends no notification to a deactivated account', function () {
    Mail::fake();
    $active = User::factory()->create();

    Notification::send([$this->user, $active], new TeamInvitationDeclined(User::factory()->create()));

    expect($this->user->notifications()->count())->toBe(0)
        ->and($active->notifications()->count())->toBe(1);
});

it('sends no email to a deactivated account', function () {
    $sent = app('mailer')->getSymfonyTransport();

    $this->user->notify(new QueuedResetPassword('token'));
    expect($sent->messages())->toHaveCount(0);

    User::factory()->create()->notify(new QueuedResetPassword('token'));
    expect($sent->messages())->toHaveCount(1);
});
