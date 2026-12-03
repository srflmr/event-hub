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
        'unit',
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
