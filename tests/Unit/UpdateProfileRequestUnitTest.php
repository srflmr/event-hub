<?php

use App\Http\Requests\UpdateProfileRequest;
use App\Models\User;

function profileRequestFor(array $attributes): UpdateProfileRequest
{
    $user = (new User)->forceFill($attributes);

    $request = new UpdateProfileRequest;
    $request->setUserResolver(fn () => $user);

    return $request;
}

it('authorizes the request by role', function (string $role, bool $allowed) {
    expect(profileRequestFor(['role' => $role])->authorize())->toBe($allowed);
})->with([
    'organizer' => ['organizer', false],
    'participant' => ['participant', true],
    'admin' => ['admin', true],
]);

// Student rules call now(), which needs the app, so feature tests cover them.
it('validates only the fields of the account type', function (array $attributes, array $fields) {
    expect(array_keys(profileRequestFor($attributes)->rules()))->toBe($fields);
})->with([
    'admin' => [['role' => 'admin'], ['name']],
    'staff participant' => [['role' => 'participant', 'participant_type' => 'staff'], ['name', 'work_unit']],
    'public participant' => [['role' => 'participant', 'participant_type' => 'public'], ['name', 'institution']],
]);
