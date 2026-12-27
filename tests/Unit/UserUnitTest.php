<?php

use App\Models\User;

it('allows mass assignment only for the profile fields', function () {
    expect((new User)->getFillable())->toBe([
        'name',
        'email',
        'password',
        'nim',
        'study_program_id',
        'batch_year',
        'work_unit',
        'institution',
    ]);
});

it('blocks mass assignment of system columns', function (string $column) {
    expect((new User)->isFillable($column))->toBeFalse();
})->with(['role', 'participant_type', 'deactivated_at', 'email_verified_at']);

it('hides the password and remember token', function () {
    expect((new User)->getHidden())->toBe(['password', 'remember_token']);
});

it('casts its attributes', function () {
    expect((new User)->getCasts())->toMatchArray([
        'email_verified_at' => 'datetime',
        'password' => 'hashed',
        'batch_year' => 'integer',
        'deactivated_at' => 'datetime',
    ]);
});

it('maps the email domain to a participant type', function (string $email, string $type) {
    expect(User::participantTypeFromEmail($email))->toBe($type);
})->with([
    'student domain' => ['budi@student.dummyuniversity.ac.id', 'student'],
    'staff domain' => ['budi@dummyuniversity.ac.id', 'staff'],
    'public domain' => ['budi@gmail.com', 'public'],
    'student subdomain' => ['budi@x.student.dummyuniversity.ac.id', 'public'],
    'staff subdomain' => ['budi@x.dummyuniversity.ac.id', 'public'],
    'student domain then another domain' => ['budi@student.dummyuniversity.ac.id.evil.com', 'public'],
    'staff domain then another domain' => ['budi@dummyuniversity.ac.id.evil.com', 'public'],
    'no at sign' => ['budi', 'public'],
]);

it('labels the account role', function (string $role, string $label) {
    $user = (new User)->forceFill(['role' => $role]);

    expect($user->role_label)->toBe($label);
})->with([
    'admin' => ['admin', 'Admin'],
    'organizer' => ['organizer', 'Penyelenggara'],
    'participant' => ['participant', 'Peserta'],
]);

it('labels the participant type', function (string $role, ?string $type, ?string $label) {
    $user = (new User)->forceFill(['role' => $role, 'participant_type' => $type]);

    expect($user->participant_type_label)->toBe($label);
})->with([
    'student' => ['participant', 'student', 'Mahasiswa'],
    'staff' => ['participant', 'staff', 'Dosen/Staf'],
    'public' => ['participant', 'public', 'Umum'],
    'admin' => ['admin', null, null],
    'organizer' => ['organizer', null, null],
]);

it('builds the avatar initials from the first two words', function (string $name, string $initials) {
    $user = (new User)->forceFill(['name' => $name]);

    expect($user->initials)->toBe($initials);
})->with([
    'two words' => ['Budi Santoso', 'BS'],
    'three words' => ['Himpunan Mahasiswa Informatika', 'HM'],
    'single word' => ['Rina', 'R'],
    'extra spaces' => ['  budi   santoso  ', 'BS'],
    'multibyte letters' => ['élodie ñuñez', 'ÉÑ'],
]);

it('lists the batch years from the current year back seven years', function () {
    expect(User::batchYearOptions(2026))->toBe([2026, 2025, 2024, 2023, 2022, 2021, 2020, 2019]);
});

it('keeps a saved batch year outside the list as a profile choice', function () {
    $user = (new User)->forceFill(['batch_year' => 2015]);

    expect($user->profileBatchYearOptions(2026))->toBe([2026, 2025, 2024, 2023, 2022, 2021, 2020, 2019, 2015]);
});

it('does not repeat a saved batch year inside the list', function () {
    $user = (new User)->forceFill(['batch_year' => 2022]);

    expect($user->profileBatchYearOptions(2026))->toBe([2026, 2025, 2024, 2023, 2022, 2021, 2020, 2019]);
});

it('derives the account status and its label', function (array $attributes, string $status, string $label) {
    // An explicit date format keeps the datetime casts from asking a database connection for one.
    $user = (new User)->setDateFormat('Y-m-d H:i:s')->forceFill($attributes);

    expect($user->account_status)->toBe($status)
        ->and($user->account_status_label)->toBe($label);
})->with([
    'verified participant' => [['role' => 'participant', 'email_verified_at' => '2026-12-01 10:00:00'], 'active', 'Aktif'],
    'unverified participant' => [['role' => 'participant', 'email_verified_at' => null], 'unverified', 'Belum verifikasi email'],
    'unverified organizer' => [['role' => 'organizer', 'email_verified_at' => null], 'pending_password', 'Belum membuat kata sandi'],
    'unverified admin' => [['role' => 'admin', 'email_verified_at' => null], 'pending_password', 'Belum membuat kata sandi'],
    'verified organizer' => [['role' => 'organizer', 'email_verified_at' => '2026-12-01 10:00:00'], 'active', 'Aktif'],
    'deactivated participant' => [['role' => 'participant', 'email_verified_at' => null, 'deactivated_at' => '2026-12-02 10:00:00'], 'inactive', 'Nonaktif'],
    'deactivated organizer' => [['role' => 'organizer', 'email_verified_at' => null, 'deactivated_at' => '2026-12-02 10:00:00'], 'inactive', 'Nonaktif'],
    'deactivated admin' => [['role' => 'admin', 'email_verified_at' => '2026-12-01 10:00:00', 'deactivated_at' => '2026-12-02 10:00:00'], 'inactive', 'Nonaktif'],
]);

it('names the event list after the role', function (string $role, string $title) {
    expect((new User)->forceFill(['role' => $role])->eventListTitle())->toBe($title);
})->with([
    'admin' => ['admin', 'Semua kegiatan'],
    'organizer' => ['organizer', 'Kegiatan yang dikelola'],
]);
