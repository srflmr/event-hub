<?php

use App\Models\AuditLog;
use App\Models\TeamMember;
use App\Models\User;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Laravel\Sanctum\PersonalAccessToken;

beforeEach(function () {
    $this->travelTo('2026-12-02 21:10:00');
    $this->user = User::factory()->student()->create();
});

/**
 * Get the fields of the form, with the changes a test needs.
 *
 * @param  array<string, mixed>  $changes
 * @return array<string, mixed>
 */
function tokenForm(array $changes = []): array
{
    return [...['name' => 'Postman demo', 'scope' => 'participant', 'lifetime' => '7', 'password' => 'password'], ...$changes];
}

it('redirects guests and unverified accounts', function () {
    $token = $this->user->createToken('Postman demo', ['participant'], now()->addDay())->accessToken;

    foreach ([['get', 'index', []], ['post', 'store', []], ['delete', 'destroy', [$token->id]]] as [$method, $route, $parameters]) {
        $this->{$method}(route("api-tokens.{$route}", $parameters))->assertRedirect(route('login'));
    }

    $this->actingAs(User::factory()->unverified()->create())
        ->post(route('api-tokens.store'), tokenForm())
        ->assertRedirect(route('verification.notice'));
    expect(PersonalAccessToken::count())->toBe(1);
});

it('links to the page in the account menu', function () {
    $this->actingAs($this->user)->get(route('home'))->assertSee('href="'.route('api-tokens.index').'"', false);
});

it('creates a token, stores only its hash and shows it once', function () {
    $this->actingAs($this->user)->get(route('api-tokens.index'))
        ->assertOk()
        ->assertSee('Belum ada token')
        ->assertDontSee('Token dibuat.');

    $this->actingAs($this->user)->post(route('api-tokens.store'), tokenForm())->assertRedirect(route('api-tokens.index'));

    $token = PersonalAccessToken::sole();
    $response = $this->actingAs($this->user)->get(route('api-tokens.index'))
        ->assertSee('Token dibuat. Salin sekarang, token ini tidak akan ditampilkan lagi.')
        ->assertSeeInOrder(['Token aktif', 'Postman demo', 'Peserta', '2 Des 2026', '21.10 WIB', '9 Des 2026', '21.10 WIB', 'Belum pernah', 'Cabut']);
    $plainText = $response->viewData('newToken');

    expect($plainText)->toStartWith($token->id.'|eventhub_')
        ->and($token->token)->toBe(hash('sha256', explode('|', $plainText)[1]))
        ->and($token->tokenable_id)->toBe($this->user->id)
        ->and($token->abilities)->toBe(['participant'])
        ->and($token->expires_at->toDateTimeString())->toBe('2026-12-09 21:10:00')
        ->and(AuditLog::count())->toBe(0);

    $this->actingAs($this->user)->get(route('api-tokens.index'))->assertDontSee($plainText)->assertDontSee('Token dibuat.');
});

it('does not keep the new token readable in the session', function () {
    $this->actingAs($this->user)->post(route('api-tokens.store'), tokenForm());

    expect(json_encode(session()->all()))->not->toContain('eventhub_');
});

it('offers the scopes and lifetimes the account may use', function (string $account, array $scopes, array $lifetimes) {
    $user = match ($account) {
        'participant' => $this->user,
        'team member' => TeamMember::factory()->accepted()->create(['member_id' => $this->user->id])->member,
        'invited' => TeamMember::factory()->create(['member_id' => $this->user->id])->member,
        'organizer' => User::factory()->organizer()->create(),
        'admin' => User::factory()->admin()->create(),
    };

    $response = $this->actingAs($user)->get(route('api-tokens.index'));
    expect(array_keys($response->viewData('scopes')))->toBe($scopes)
        ->and(array_keys($response->viewData('lifetimes')))->toBe($lifetimes);

    foreach (['participant', 'manager', 'admin', '*'] as $scope) {
        $response = $this->actingAs($user)->post(route('api-tokens.store'), tokenForm(['scope' => $scope]));
        in_array($scope, $scopes, true) ? $response->assertSessionHasNoErrors() : $response->assertSessionHasErrors('scope');
        $this->travel(1)->minutes();
    }

    foreach (['1', '365', '7.5'] as $lifetime) {
        $response = $this->actingAs($user)->post(route('api-tokens.store'), tokenForm(['scope' => $scopes[0], 'lifetime' => $lifetime]));
        in_array((int) $lifetime, $lifetimes, true) && $lifetime !== '7.5' ? $response->assertSessionHasNoErrors() : $response->assertSessionHasErrors('lifetime');
    }
})->with([
    ['participant', ['participant'], [7, 30, 90, 365]],
    ['team member', ['participant', 'manager'], [7, 30, 90, 365]],
    ['invited', ['participant'], [7, 30, 90, 365]],
    ['organizer', ['manager'], [7, 30, 90, 365]],
    ['admin', ['admin'], [7, 30, 90]],
]);

it('shows the scope of a token, also after the user left the team', function () {
    $this->user->createToken('Skrip kegiatan', ['manager'], now()->addDay());
    // Not made on this page, but the page must still open.
    $this->user->createToken('Dari tinker', expiresAt: now()->addDay());

    $this->actingAs($this->user)->get(route('api-tokens.index'))->assertSeeInOrder(['Token aktif', 'Skrip kegiatan', 'Pengelola', '2 Des 2026']);
});

it('asks for the password and a name', function () {
    $this->actingAs($this->user)
        ->from(route('api-tokens.index'))
        ->post(route('api-tokens.store'), tokenForm(['name' => str_repeat('a', 51), 'password' => 'salah']))
        ->assertRedirect(route('api-tokens.index'))
        ->assertSessionHasErrors(['name' => 'Kolom nama token tidak boleh lebih dari 50 karakter.', 'password' => 'Kata sandi salah.']);

    expect(PersonalAccessToken::count())->toBe(0);
});

it('allows 5 active tokens, not counting expired ones', function () {
    $this->user->createToken('Lama', ['participant'], now()->subMinute());
    User::factory()->create()->createToken('Milik orang lain', ['participant'], now()->addDay());

    foreach (range(1, 4) as $number) {
        $this->user->createToken("Token {$number}", ['participant'], now()->addDay());
    }

    $this->actingAs($this->user)->post(route('api-tokens.store'), tokenForm())->assertSessionHas('new_token');
    $this->actingAs($this->user)->post(route('api-tokens.store'), tokenForm(['name' => 'Keenam']))
        ->assertSessionHas('error', 'Sudah ada 5 token aktif. Cabut salah satu untuk membuat token baru.');

    expect($this->user->activeTokens()->count())->toBe(5);
    $this->actingAs($this->user)->get(route('api-tokens.index'))
        ->assertDontSee('Lama')
        ->assertDontSee('Milik orang lain');
});

it('limits how often a password can be tried', function () {
    foreach (range(1, 5) as $attempt) {
        $this->actingAs($this->user)->post(route('api-tokens.store'), tokenForm(['password' => 'salah']))->assertSessionHasErrors('password');
    }

    $this->actingAs($this->user)->post(route('api-tokens.store'), tokenForm())->assertTooManyRequests();
});

it('revokes only a token of the user', function () {
    $token = $this->user->createToken('Postman demo', ['participant'], now()->addDay())->accessToken;
    $other = User::factory()->create()->createToken('Milik orang lain', ['participant'], now()->addDay())->accessToken;

    $this->actingAs($this->user)->delete(route('api-tokens.destroy', $other))->assertNotFound();
    $this->actingAs($this->user)->delete(route('api-tokens.destroy', $token))
        ->assertRedirect(route('api-tokens.index'))
        ->assertSessionHas('success', 'Token Postman demo dicabut.');

    expect(PersonalAccessToken::sole()->id)->toBe($other->id);
});

it('records the tokens of organizers and admins in the audit log, without the token itself', function () {
    $organizer = User::factory()->organizer()->create();

    $this->actingAs($organizer)->post(route('api-tokens.store'), tokenForm(['scope' => 'manager']));
    $token = PersonalAccessToken::sole();
    $this->actingAs($organizer)->delete(route('api-tokens.destroy', $token));

    expect(AuditLog::orderBy('id')->get()->map->only(['actor_id', 'action', 'subject_type', 'subject_id', 'details'])->all())->toBe([
        ['actor_id' => $organizer->id, 'action' => 'user.token_created', 'subject_type' => 'user', 'subject_id' => $organizer->id, 'details' => ['name' => 'Postman demo', 'scope' => 'manager', 'token_id' => $token->id]],
        ['actor_id' => $organizer->id, 'action' => 'user.token_revoked', 'subject_type' => 'user', 'subject_id' => $organizer->id, 'details' => ['name' => 'Postman demo', 'token_id' => $token->id]],
    ])->and(DB::table('audit_logs')->pluck('details')->implode(''))->not->toContain('eventhub_');
});

it('revokes every token of the user when the password changes', function (Closure $change) {
    $other = User::factory()->create()->createToken('Milik orang lain', ['participant'], now()->addDay())->accessToken;
    $this->user->createToken('Postman demo', ['participant'], now()->addDay());
    $this->user->createToken('Aplikasi portal kampus', ['participant'], now()->addDay());

    $change->call($this)->assertSessionHasNoErrors()->assertSessionHas('success');

    expect(PersonalAccessToken::sole()->id)->toBe($other->id);
})->with([
    'on the profile page' => fn () => $this->actingAs($this->user)->put(route('profile.password.update'), [
        'current_password' => 'password',
        'password' => 'kata sandi baru yang panjang',
        'password_confirmation' => 'kata sandi baru yang panjang',
    ]),
    'with a reset link' => fn () => $this->post(route('password.update'), [
        'token' => Password::createToken($this->user),
        'email' => $this->user->email,
        'password' => 'kata sandi baru yang panjang',
        'password_confirmation' => 'kata sandi baru yang panjang',
    ]),
]);

it('keeps the tokens when the password change fails', function () {
    $this->user->createToken('Postman demo', ['participant'], now()->addDay());

    $this->actingAs($this->user)->put(route('profile.password.update'), ['current_password' => 'salah'])->assertSessionHasErrorsIn('updatePassword', 'current_password');

    expect($this->user->tokens()->count())->toBe(1);
});

it('deletes tokens that expired more than a day ago', function () {
    $this->user->createToken('Lama', ['participant'], now()->subHours(25));
    $this->user->createToken('Baru lewat', ['participant'], now()->subHours(23));
    $this->user->createToken('Aktif', ['participant'], now()->addDay());

    $scheduled = collect(app(Schedule::class)->events())->first(fn ($event) => str_contains($event->command, 'sanctum:prune-expired --hours=24'));
    expect($scheduled?->expression)->toBe('0 * * * *');

    $this->artisan('sanctum:prune-expired', ['--hours' => 24])->assertSuccessful();
    expect($this->user->tokens()->pluck('name')->all())->toBe(['Baru lewat', 'Aktif']);
});
