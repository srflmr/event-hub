<?php

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;

const AUDIT_NEW_PASSWORD = 'kata-sandi-audit-yang-baru';

beforeEach(function () {
    Notification::fake();
    $this->admin = User::factory()->admin()->create();
});

/**
 * Get the only log entry and check who did it to which account.
 */
function onlyAccountLog(User $actor, string $action, User $account): AuditLog
{
    $log = AuditLog::sole();

    expect($log->actor_id)->toBe($actor->id)
        ->and($log->action)->toBe($action)
        ->and($log->subject_type)->toBe('user')
        ->and($log->subject_id)->toBe($account->id);

    return $log;
}

it('records an account created by an admin', function () {
    $this->actingAs($this->admin)
        ->post(route('admin.accounts.store'), ['name' => 'UKM Fotografi', 'email' => 'ukm.fotografi@dummyuniversity.ac.id', 'role' => 'organizer'])
        ->assertSessionHas('success');

    $account = User::where('email', 'ukm.fotografi@dummyuniversity.ac.id')->sole();

    expect(onlyAccountLog($this->admin, 'user.created', $account)->details)->toBe(['role' => 'organizer']);
});

it('records a renamed unit with its old and new name', function () {
    $organizer = User::factory()->organizer()->create(['name' => 'HMIF']);

    $this->actingAs($this->admin)->put(route('admin.accounts.update', $organizer), ['name' => 'Himpunan Mahasiswa Informatika']);

    expect(onlyAccountLog($this->admin, 'user.renamed', $organizer)->details)
        ->toEqual(['changes' => ['name' => ['old' => 'HMIF', 'new' => 'Himpunan Mahasiswa Informatika']]]);
});

it('records a new set-password link only when it is sent', function () {
    $organizer = User::factory()->organizer()->unverified()->create();

    $this->actingAs($this->admin)->post(route('admin.accounts.setup-link', $organizer))->assertSessionHas('success');
    $this->actingAs($this->admin)->post(route('admin.accounts.setup-link', $organizer))->assertSessionHas('error');

    onlyAccountLog($this->admin, 'user.setup_link_sent', $organizer);
});

it('records a profile change by an admin', function () {
    $this->admin->update(['name' => 'Nama Lama']);

    $this->actingAs($this->admin)->put(route('profile.update'), ['name' => 'Nama Baru'])->assertSessionHas('success');

    expect(onlyAccountLog($this->admin, 'user.profile_updated', $this->admin)->details)
        ->toEqual(['changes' => ['name' => ['old' => 'Nama Lama', 'new' => 'Nama Baru']]]);
});

it('records a changed password without the password', function () {
    $this->actingAs($this->admin)->put(route('profile.password.update'), [
        'current_password' => 'password',
        'password' => AUDIT_NEW_PASSWORD,
        'password_confirmation' => AUDIT_NEW_PASSWORD,
    ])->assertSessionHas('success');

    expect(onlyAccountLog($this->admin, 'user.password_changed', $this->admin)->details)->toBeNull();
});

it('records a password set with a reset link as done by the account owner', function () {
    $organizer = User::factory()->organizer()->create();

    $this->post(route('password.update'), [
        'token' => Password::createToken($organizer),
        'email' => $organizer->email,
        'password' => AUDIT_NEW_PASSWORD,
        'password_confirmation' => AUDIT_NEW_PASSWORD,
    ])->assertRedirect(route('login'));

    expect(onlyAccountLog($organizer, 'user.password_reset', $organizer)->details)->toBeNull();
});

it('records nothing when participants change their own account', function () {
    $participant = User::factory()->publicParticipant()->create();

    $this->actingAs($participant)->put(route('profile.update'), ['name' => 'Nama Baru', 'institution' => ''])->assertSessionHas('success');
    $this->put(route('profile.password.update'), [
        'current_password' => 'password',
        'password' => AUDIT_NEW_PASSWORD,
        'password_confirmation' => AUDIT_NEW_PASSWORD,
    ])->assertSessionHas('success');
    auth()->logout();
    $this->post(route('password.update'), [
        'token' => Password::createToken($participant),
        'email' => $participant->email,
        'password' => AUDIT_NEW_PASSWORD.'-lagi',
        'password_confirmation' => AUDIT_NEW_PASSWORD.'-lagi',
    ])->assertRedirect(route('login'));

    expect(AuditLog::count())->toBe(0);
});
