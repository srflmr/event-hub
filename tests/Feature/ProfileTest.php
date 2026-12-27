<?php

use App\Models\StudyProgram;
use App\Models\User;
use Illuminate\Support\Facades\Hash;

// Test files share one process, so these names must not clash with other files.
const PROFILE_CURRENT_PASSWORD = 'kata-sandi-profil-saat-ini';
const PROFILE_NEW_PASSWORD = 'kata-sandi-profil-yang-baru';

/**
 * Build a password change form submission.
 *
 * @return array<string, string>
 */
function passwordChangeForm(string $current = PROFILE_CURRENT_PASSWORD, string $new = PROFILE_NEW_PASSWORD): array
{
    return [
        'current_password' => $current,
        'password' => $new,
        'password_confirmation' => $new,
    ];
}

/**
 * Create a user with a known password.
 */
function userWithPassword(): User
{
    return User::factory()->staff()->create(['password' => PROFILE_CURRENT_PASSWORD]);
}

it('redirects guests to the login page', function (string $method, string $route) {
    $this->{$method}(route($route))->assertRedirect(route('login'));
})->with([
    'show page' => ['get', 'profile.edit'],
    'update profile' => ['put', 'profile.update'],
    'change password' => ['put', 'profile.password.update'],
]);

it('links the profile menu item in the navbar to the profile page', function () {
    $user = User::factory()->create(['name' => 'Budi Santoso']);

    $this->actingAs($user)
        ->get(route('home'))
        ->assertOk()
        ->assertSee('href="'.route('profile.edit').'"', false)
        ->assertSee('Budi Santoso');
});

it('shows only the editable fields of each account type', function (string $state, string $label, array $shown, array $hidden) {
    $user = User::factory()->{$state}()->create();

    $response = $this->actingAs($user)
        ->get(route('profile.edit'))
        ->assertOk()
        ->assertViewIs('profile.edit')
        ->assertSee($user->email)
        ->assertSee($label)
        ->assertSee('action="'.route('profile.update').'"', false)
        ->assertSee('Simpan perubahan')
        ->assertSee('Simpan kata sandi')
        ->assertDontSee('name="email"', false)
        ->assertDontSee('name="nim"', false)
        ->assertDontSee('name="role"', false)
        ->assertDontSee('name="participant_type"', false);

    foreach ($shown as $field) {
        $response->assertSee('name="'.$field.'"', false);
    }

    foreach ($hidden as $field) {
        $response->assertDontSee('name="'.$field.'"', false);
    }
})->with([
    'student' => ['student', 'Mahasiswa', ['name', 'study_program_id', 'batch_year'], ['work_unit', 'institution']],
    'staff' => ['staff', 'Dosen/Staf', ['name', 'work_unit'], ['study_program_id', 'batch_year', 'institution']],
    'public' => ['publicParticipant', 'Umum', ['name', 'institution'], ['study_program_id', 'batch_year', 'work_unit']],
    'admin' => ['admin', 'Admin', ['name'], ['study_program_id', 'batch_year', 'work_unit', 'institution']],
]);

it('shows the nim of a student as read-only text', function () {
    $student = User::factory()->student()->create();

    $this->actingAs($student)
        ->get(route('profile.edit'))
        ->assertOk()
        ->assertSee('NIM')
        ->assertSee($student->nim);
});

it('shows organizers their data without a profile form', function () {
    $organizer = User::factory()->organizer()->create();

    $this->actingAs($organizer)
        ->get(route('profile.edit'))
        ->assertOk()
        ->assertSee($organizer->name)
        ->assertSee($organizer->email)
        ->assertSee('Penyelenggara')
        ->assertSee('Nama unit hanya bisa diubah oleh admin.')
        ->assertDontSee('action="'.route('profile.update').'"', false)
        ->assertDontSee('Simpan perubahan')
        ->assertDontSee('name="name"', false)
        ->assertSee('action="'.route('profile.password.update').'"', false)
        ->assertSee('Simpan kata sandi');
});

it('lets each account type update its own fields and ignores the rest', function (string $state, Closure $editable) {
    $user = User::factory()->{$state}()->create();
    $original = $user->fresh()->only(['email', 'nim', 'role', 'participant_type', 'study_program_id', 'batch_year', 'work_unit', 'institution']);
    $fields = $editable();

    $this->actingAs($user)
        ->from(route('profile.edit'))
        ->put(route('profile.update'), [
            ...$fields,
            'email' => 'baru@example.com',
            'nim' => '9999999999',
            'role' => 'admin',
            'participant_type' => 'staff',
            'study_program_id' => $fields['study_program_id'] ?? StudyProgram::factory()->create()->id,
            'batch_year' => $fields['batch_year'] ?? now()->year - 6,
            'work_unit' => $fields['work_unit'] ?? 'Unit Lain',
            'institution' => $fields['institution'] ?? 'Instansi Lain',
        ])
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('profile.edit'))
        ->assertSessionHas('success', 'Perubahan disimpan.');

    // Editable fields take the new values, every other field keeps its old value.
    $expected = [...$original, ...$fields];

    expect($user->refresh()->only(array_keys($expected)))->toEqual($expected);
})->with([
    'student' => ['student', fn () => [
        'name' => 'Nama Mahasiswa Baru',
        'study_program_id' => StudyProgram::factory()->create()->id,
        'batch_year' => now()->year - 2,
    ]],
    'staff' => ['staff', fn () => ['name' => 'Nama Staf Baru', 'work_unit' => 'Perpustakaan Pusat']],
    'public' => ['publicParticipant', fn () => ['name' => 'Nama Umum Baru', 'institution' => 'Komunitas Baru']],
    'admin' => ['admin', fn () => ['name' => 'Nama Admin Baru']],
]);

it('lets a student keep a batch year that has left the list', function () {
    $user = User::factory()->student()->create(['batch_year' => now()->year - 10]);

    $this->actingAs($user)
        ->from(route('profile.edit'))
        ->put(route('profile.update'), [
            'name' => $user->name,
            'study_program_id' => $user->study_program_id,
            'batch_year' => now()->year - 10,
        ])
        ->assertSessionHasNoErrors();

    expect($user->refresh()->batch_year)->toBe(now()->year - 10);
});

it('lets a public participant clear the institution', function () {
    $user = User::factory()->publicParticipant()->create(['institution' => 'Instansi Lama']);

    $this->actingAs($user)
        ->put(route('profile.update'), ['name' => $user->name, 'institution' => ''])
        ->assertSessionHasNoErrors();

    expect($user->refresh()->institution)->toBeNull();
});

it('forbids organizers from updating the profile', function () {
    $organizer = User::factory()->organizer()->create(['name' => 'Pusat Karier']);

    $this->actingAs($organizer)
        ->put(route('profile.update'), ['name' => 'Nama Baru'])
        ->assertForbidden();

    expect($organizer->refresh()->name)->toBe('Pusat Karier');
});

it('rejects invalid profile data', function (string $state, array $data, string $field) {
    $user = User::factory()->{$state}()->create();
    $original = $user->fresh()->getAttributes();

    $this->actingAs($user)
        ->from(route('profile.edit'))
        ->put(route('profile.update'), $data)
        ->assertRedirect(route('profile.edit'))
        ->assertSessionHasErrors($field);

    expect($user->refresh()->getAttributes())->toEqual($original);
})->with([
    'empty name' => ['publicParticipant', ['name' => ''], 'name'],
    'unknown study program' => ['student', ['name' => 'Budi', 'study_program_id' => 999999, 'batch_year' => now()->year - 2], 'study_program_id'],
    'batch year too early' => ['student', fn () => ['name' => 'Budi', 'batch_year' => now()->year - 8], 'batch_year'],
    'batch year in the future' => ['student', fn () => ['name' => 'Budi', 'batch_year' => now()->year + 1], 'batch_year'],
    'missing unit for staff' => ['staff', ['name' => 'Rina', 'work_unit' => ''], 'work_unit'],
    'long name' => ['publicParticipant', ['name' => str_repeat('a', 101)], 'name'],
    'long institution' => ['publicParticipant', ['name' => 'Budi', 'institution' => str_repeat('a', 151)], 'institution'],
]);

it('rejects an invalid password change', function (array $form, string $field) {
    $user = userWithPassword();
    $user->forceFill(['remember_token' => 'token-lama'])->save();
    $sessionId = session()->getId();

    $this->actingAs($user)
        ->withCookie(config('session.cookie'), $sessionId)
        ->from(route('profile.edit'))
        ->put(route('profile.password.update'), $form)
        ->assertRedirect(route('profile.edit'))
        ->assertSessionHasErrorsIn('updatePassword', $field)
        ->assertSessionDoesntHaveErrors($field);

    $user->refresh();

    expect(Hash::check(PROFILE_CURRENT_PASSWORD, $user->password))->toBeTrue()
        ->and($user->remember_token)->toBe('token-lama')
        ->and(session()->getId())->toBe($sessionId);
})->with([
    'wrong current password' => [passwordChangeForm(current: 'kata-sandi-yang-salah-sekali'), 'current_password'],
    'new password equal to the current one' => [passwordChangeForm(new: PROFILE_CURRENT_PASSWORD), 'password'],
    'new password too short' => [passwordChangeForm(new: 'pendek'), 'password'],
]);

it('shows password errors from the update password bag', function () {
    $user = userWithPassword();

    $this->actingAs($user)
        ->from(route('profile.edit'))
        ->put(route('profile.password.update'), passwordChangeForm(current: 'kata-sandi-yang-salah-sekali'));

    $html = $this->get(route('profile.edit'))
        ->assertOk()
        ->assertSee('Kata sandi salah.')
        ->getContent();

    // Only the current password input is marked invalid, not the profile fields.
    expect(substr_count($html, 'is-invalid'))->toBe(1);
});

it('changes the password and keeps the user logged in', function () {
    $user = userWithPassword();
    $user->forceFill(['remember_token' => 'token-lama'])->save();
    $sessionId = session()->getId();

    $this->actingAs($user)
        ->withCookie(config('session.cookie'), $sessionId)
        ->put(route('profile.password.update'), passwordChangeForm())
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('profile.edit'))
        ->assertSessionHas('success', 'Kata sandi disimpan.');

    $user->refresh();

    expect(Hash::check(PROFILE_NEW_PASSWORD, $user->password))->toBeTrue()
        ->and(Hash::check(PROFILE_CURRENT_PASSWORD, $user->password))->toBeFalse()
        ->and($user->remember_token)->not->toBe('token-lama')
        ->and(session()->getId())->not->toBe($sessionId);

    $this->assertAuthenticatedAs($user);

    $this->get(route('profile.edit'))
        ->assertOk()
        ->assertSee('Kata sandi disimpan.');
});

it('lets organizers change their own password', function () {
    $organizer = User::factory()->organizer()->create(['password' => PROFILE_CURRENT_PASSWORD]);

    $this->actingAs($organizer)
        ->put(route('profile.password.update'), passwordChangeForm())
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('profile.edit'));

    expect(Hash::check(PROFILE_NEW_PASSWORD, $organizer->refresh()->password))->toBeTrue();
});

it('limits password change attempts to five per minute', function () {
    $user = userWithPassword();
    $form = passwordChangeForm(current: 'kata-sandi-yang-salah-sekali');

    for ($attempt = 1; $attempt <= 5; $attempt++) {
        $this->actingAs($user)
            ->put(route('profile.password.update'), $form)
            ->assertRedirect();
    }

    $this->actingAs($user)
        ->put(route('profile.password.update'), $form)
        ->assertTooManyRequests();
});
