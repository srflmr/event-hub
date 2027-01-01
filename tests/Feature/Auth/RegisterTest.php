<?php

use App\Models\StudyProgram;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Testing\TestResponse;

beforeEach(function () {
    Notification::fake();
});

/**
 * Build a valid registration payload for a public participant.
 *
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function registrationData(array $overrides = []): array
{
    return array_merge([
        'name' => 'Budi Santoso',
        'email' => 'budi@example.com',
        'password' => 'kata-sandi-yang-panjang',
        'password_confirmation' => 'kata-sandi-yang-panjang',
        'captcha' => 'abc12',
    ], $overrides);
}

/**
 * Submit the registration form with a known CAPTCHA phrase.
 *
 * @param  array<string, mixed>  $data
 */
function submitRegistration(array $data): TestResponse
{
    return test()->withSession(['register_captcha_phrase' => 'abc12'])
        ->from(route('register'))
        ->post(route('register'), $data);
}

it('shows the register page with a captcha image to guests', function () {
    StudyProgram::factory()->create(['name' => 'Program Studi Informatika']);

    $this->get(route('register'))
        ->assertOk()
        ->assertViewIs('auth.register')
        ->assertSee('Buat akun peserta')
        ->assertSee('data:image/', false)
        ->assertSee('Program Studi Informatika')
        ->assertSee('data-participant-type="student"', false)
        ->assertSee('data-participant-type="staff"', false)
        ->assertSee('data-participant-type="public"', false)
        ->assertSee('placeholder="Contoh: Biro Kemahasiswaan"', false)
        ->assertSee('placeholder="Contoh: SMA Negeri 5"', false)
        ->assertSee('js/register.js');

    expect(session('register_captcha_phrase'))->toBeString()->not->toBeEmpty();
});

it('registers a student with only the student fields', function () {
    $studyProgram = StudyProgram::factory()->create();

    submitRegistration(registrationData([
        'email' => 'budi@student.dummyuniversity.ac.id',
        'nim' => '2201234567',
        'study_program_id' => $studyProgram->id,
        'batch_year' => now()->year - 4,
        'work_unit' => 'Biro Akademik',
        'institution' => 'PT Contoh',
    ]))
        ->assertRedirect(route('verification.notice'))
        ->assertSessionHas('success', 'Akun dibuat. Cek email Anda untuk verifikasi.');

    $user = User::where('email', 'budi@student.dummyuniversity.ac.id')->firstOrFail();

    expect($user->role)->toBe('participant')
        ->and($user->participant_type)->toBe('student')
        ->and($user->nim)->toBe('2201234567')
        ->and($user->study_program_id)->toBe($studyProgram->id)
        ->and($user->batch_year)->toBe(now()->year - 4)
        ->and($user->work_unit)->toBeNull()
        ->and($user->institution)->toBeNull()
        ->and($user->password)->not->toBe('kata-sandi-yang-panjang')
        ->and(Hash::check('kata-sandi-yang-panjang', $user->password))->toBeTrue();

    $this->assertAuthenticatedAs($user);
});

it('registers a staff member with only the staff fields', function () {
    $studyProgram = StudyProgram::factory()->create();

    submitRegistration(registrationData([
        'email' => 'siti@dummyuniversity.ac.id',
        'work_unit' => 'Biro Akademik',
        'nim' => '2201234567',
        'study_program_id' => $studyProgram->id,
        'batch_year' => now()->year - 4,
        'institution' => 'PT Contoh',
    ]))->assertRedirect(route('verification.notice'));

    $user = User::where('email', 'siti@dummyuniversity.ac.id')->firstOrFail();

    expect($user->role)->toBe('participant')
        ->and($user->participant_type)->toBe('staff')
        ->and($user->work_unit)->toBe('Biro Akademik')
        ->and($user->nim)->toBeNull()
        ->and($user->study_program_id)->toBeNull()
        ->and($user->batch_year)->toBeNull()
        ->and($user->institution)->toBeNull()
        ->and(Hash::check('kata-sandi-yang-panjang', $user->password))->toBeTrue();

    $this->assertAuthenticatedAs($user);
});

it('registers a public participant with only the public fields', function () {
    submitRegistration(registrationData([
        'institution' => 'PT Contoh',
        'nim' => '2201234567',
        'work_unit' => 'Biro Akademik',
    ]))->assertRedirect(route('verification.notice'));

    $user = User::where('email', 'budi@example.com')->firstOrFail();

    expect($user->role)->toBe('participant')
        ->and($user->participant_type)->toBe('public')
        ->and($user->institution)->toBe('PT Contoh')
        ->and($user->nim)->toBeNull()
        ->and($user->work_unit)->toBeNull()
        ->and(Hash::check('kata-sandi-yang-panjang', $user->password))->toBeTrue();

    $this->assertAuthenticatedAs($user);
});

it('registers a public participant without an institution', function () {
    submitRegistration(registrationData())->assertRedirect(route('verification.notice'));

    expect(User::where('email', 'budi@example.com')->value('institution'))->toBeNull();
});

it('stores the email in lowercase and takes the type from it', function () {
    submitRegistration(registrationData([
        'email' => '  Siti@DummyUniversity.AC.ID ',
        'work_unit' => 'Biro Akademik',
    ]))->assertRedirect(route('verification.notice'));

    $user = User::where('email', 'siti@dummyuniversity.ac.id')->firstOrFail();

    expect($user->participant_type)->toBe('staff');
});

it('treats look-alike domains as public', function (string $email) {
    submitRegistration(registrationData(['email' => $email]))->assertRedirect(route('verification.notice'));

    expect(User::where('email', $email)->value('participant_type'))->toBe('public');
})->with([
    'subdomain' => 'x@other.dummyuniversity.ac.id',
    'suffix' => 'x@dummyuniversity.ac.id.example.com',
]);

it('ignores a submitted role and participant type', function () {
    submitRegistration(registrationData([
        'role' => 'admin',
        'participant_type' => 'staff',
    ]))->assertRedirect(route('verification.notice'));

    $user = User::where('email', 'budi@example.com')->firstOrFail();

    expect($user->role)->toBe('participant')
        ->and($user->participant_type)->toBe('public');
});

it('accepts the captcha answer in any letter case', function () {
    submitRegistration(registrationData(['captcha' => 'ABC12']))->assertRedirect(route('verification.notice'));

    expect(User::where('email', 'budi@example.com')->exists())->toBeTrue();
});

it('rejects a wrong captcha and consumes the phrase', function () {
    submitRegistration(registrationData(['captcha' => 'salah']))
        ->assertRedirect(route('register'))
        ->assertSessionHasErrors(['captcha' => 'Jawaban CAPTCHA salah.'])
        ->assertSessionMissing('register_captcha_phrase');

    $oldInput = session()->getOldInput();

    expect(User::count())->toBe(0)
        ->and($oldInput)->toHaveKey('email')
        ->and($oldInput)->not->toHaveKeys(['password', 'password_confirmation', 'captcha']);

    $this->assertGuest();
});

it('rejects a captcha without a phrase in the session', function () {
    $this->from(route('register'))
        ->post(route('register'), registrationData())
        ->assertSessionHasErrors('captcha');

    expect(User::count())->toBe(0);
});

it('shows only the captcha error when the captcha is wrong', function () {
    User::factory()->create(['email' => 'budi@example.com']);

    submitRegistration(registrationData(['captcha' => 'salah', 'password' => 'pendek']))
        ->assertSessionHasErrors('captcha')
        ->assertSessionDoesntHaveErrors(['email', 'password']);

    expect(User::count())->toBe(1);
});

it('consumes the captcha phrase when other fields fail validation', function () {
    submitRegistration(registrationData(['password' => 'pendek', 'password_confirmation' => 'pendek']))
        ->assertSessionHasErrors('password')
        ->assertSessionMissing('register_captcha_phrase');
});

it('validates the registration form', function (array $overrides, string $field) {
    StudyProgram::factory()->create(['id' => 1]);
    User::factory()->student()->create([
        'email' => 'taken@example.com',
        'nim' => '1111111111',
    ]);

    $student = [
        'email' => 'budi@student.dummyuniversity.ac.id',
        'nim' => '2201234567',
        'study_program_id' => 1,
        'batch_year' => now()->year - 4,
    ];

    submitRegistration(registrationData(array_merge($student, $overrides)))
        ->assertSessionHasErrors($field);

    expect(User::count())->toBe(1);
})->with([
    'short password' => [['password' => 'pendek-sekali', 'password_confirmation' => 'pendek-sekali'], 'password'],
    'unconfirmed password' => [['password_confirmation' => 'kata-sandi-yang-berbeda'], 'password'],
    'non-digit nim' => [['nim' => '22A1234567'], 'nim'],
    'short nim' => [['nim' => '1234567'], 'nim'],
    'long nim' => [['nim' => str_repeat('1', 21)], 'nim'],
    'long name' => [['name' => str_repeat('a', 101)], 'name'],
    'long institution for public' => [['email' => 'umum@example.com', 'institution' => str_repeat('a', 151)], 'institution'],
    'duplicate email' => [['email' => 'taken@example.com'], 'email'],
    'duplicate nim' => [['nim' => '1111111111'], 'nim'],
    'batch year too early' => [fn () => ['batch_year' => now()->year - 8], 'batch_year'],
    'batch year in the future' => [fn () => ['batch_year' => now()->year + 1], 'batch_year'],
    'missing study program' => [['study_program_id' => ''], 'study_program_id'],
    'unknown study program' => [['study_program_id' => 999], 'study_program_id'],
    'missing unit for staff' => [['email' => 'siti@dummyuniversity.ac.id', 'work_unit' => ''], 'work_unit'],
]);

it('names the fields in Indonesian in error messages', function () {
    StudyProgram::factory()->create(['id' => 1]);

    submitRegistration(registrationData([
        'email' => 'budi@student.dummyuniversity.ac.id',
        'nim' => '2201234567',
        'study_program_id' => 1,
        'batch_year' => '',
    ]))->assertSessionHasErrors('batch_year');

    expect(session('errors')->first('batch_year'))->toContain('angkatan');
});

it('names the work unit in Indonesian in the error message', function () {
    submitRegistration(registrationData(['email' => 'siti@dummyuniversity.ac.id', 'work_unit' => '']))
        ->assertSessionHasErrors('work_unit');

    expect(session('errors')->first('work_unit'))->toContain('unit kerja');
});

it('limits registration attempts to three per minute', function () {
    foreach (range(1, 3) as $attempt) {
        $this->post(route('register'), registrationData(['captcha' => 'salah']))->assertRedirect();
    }

    $this->post(route('register'), registrationData(['captcha' => 'salah']))->assertTooManyRequests();
});
