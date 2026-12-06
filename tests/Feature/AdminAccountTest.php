<?php

use App\Models\User;
use App\Notifications\AccountCreated;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

// Test files share one process, so these names must not clash with other files.
const ADMIN_ACCOUNT_NEW_PASSWORD = 'kata-sandi-akun-baru-admin';

/**
 * Build the URL of an admin account route, with an organizer as the target where needed.
 */
function adminAccountUrl(string $route): string
{
    return in_array($route, ['index', 'store'], true)
        ? route('admin.accounts.'.$route)
        : route('admin.accounts.'.$route, User::factory()->organizer()->unverified()->create());
}

/**
 * Build an email as the account table renders it, with a <wbr> after every "@" and ".".
 */
function tableEmail(string $email): string
{
    return implode('<wbr>', preg_split('/(?<=[@.])/', $email)).'<wbr>';
}

/**
 * Build a valid create-account form submission.
 *
 * @return array<string, string>
 */
function createAccountForm(array $overrides = []): array
{
    return [
        'name' => 'UKM Fotografi',
        'email' => 'ukm.fotografi@dummyuniversity.ac.id',
        'role' => 'organizer',
        ...$overrides,
    ];
}

it('redirects guests to the login page', function (string $method, string $route) {
    $this->{$method}(adminAccountUrl($route))->assertRedirect(route('login'));
})->with([
    'index' => ['get', 'index'],
    'store' => ['post', 'store'],
    'edit' => ['get', 'edit'],
    'update' => ['put', 'update'],
    'setup link' => ['post', 'setup-link'],
]);

it('forbids accounts that are not admins', function (string $state, string $method, string $route) {
    Notification::fake();

    $user = User::factory()->{$state}()->create();

    $this->actingAs($user)->{$method}(adminAccountUrl($route), createAccountForm())->assertForbidden();

    Notification::assertNothingSent();
})->with(['organizer', 'staff'])->with([
    'index' => ['get', 'index'],
    'store' => ['post', 'store'],
    'edit' => ['get', 'edit'],
    'update' => ['put', 'update'],
    'setup link' => ['post', 'setup-link'],
]);

it('sends an unverified admin to the verification notice', function () {
    $admin = User::factory()->admin()->unverified()->create();

    $this->actingAs($admin)
        ->get(route('admin.accounts.index'))
        ->assertRedirect(route('verification.notice'));
});

it('lists every account with its role, type and status', function () {
    $admin = User::factory()->admin()->create(['name' => 'Admin Kemahasiswaan']);
    $organizer = User::factory()->organizer()->unverified()->create(['name' => 'UKM Fotografi']);
    $student = User::factory()->student()->unverified()->create(['name' => 'Budi Santoso']);
    $staff = User::factory()->staff()->create(['name' => 'Rina Kusuma']);

    $response = $this->actingAs($admin)
        ->get(route('admin.accounts.index'))
        ->assertOk()
        ->assertViewIs('admin.accounts.index')
        ->assertSee('Kelola akun')
        ->assertSee('Admin Kemahasiswaan (Anda)')
        ->assertSee(['Admin', 'Penyelenggara', 'Peserta', 'Mahasiswa', 'Dosen/Staf'])
        ->assertSee(['Aktif', 'Belum membuat kata sandi', 'Belum verifikasi email']);

    foreach ([$admin, $organizer, $student, $staff] as $account) {
        $response->assertSee($account->name)->assertSee(tableEmail($account->email), false);
    }

    $response->assertDontSee('UKM Fotografi (Anda)');
});

it('searches accounts by name and email', function (string $search) {
    $admin = User::factory()->admin()->create(['name' => 'Admin Kemahasiswaan', 'email' => 'admin@dummyuniversity.ac.id']);
    User::factory()->staff()->create(['name' => 'Budi Santoso', 'email' => 'budi.santoso@dummyuniversity.ac.id']);
    User::factory()->staff()->create(['name' => 'Rina Kusuma', 'email' => 'rina.kusuma@dummyuniversity.ac.id']);

    $this->actingAs($admin)
        ->get(route('admin.accounts.index', ['search' => $search]))
        ->assertOk()
        ->assertSee(tableEmail('budi.santoso@dummyuniversity.ac.id'), false)
        ->assertDontSee(tableEmail('rina.kusuma@dummyuniversity.ac.id'), false)
        ->assertDontSee(tableEmail('admin@dummyuniversity.ac.id'), false);
})->with(['name' => 'Budi', 'email' => 'budi.santoso@']);

it('filters accounts by role', function () {
    $admin = User::factory()->admin()->create(['email' => 'admin@dummyuniversity.ac.id']);
    User::factory()->organizer()->create(['name' => 'Pusat Karier']);
    User::factory()->staff()->create(['name' => 'Budi Santoso']);

    $this->actingAs($admin)
        ->get(route('admin.accounts.index', ['role' => 'organizer']))
        ->assertOk()
        ->assertSee('Pusat Karier')
        ->assertDontSee('Budi Santoso')
        ->assertDontSee(tableEmail('admin@dummyuniversity.ac.id'), false);
});

it('filters accounts by participant type', function () {
    $admin = User::factory()->admin()->create(['email' => 'admin@dummyuniversity.ac.id']);
    User::factory()->student()->create(['name' => 'Budi Santoso']);
    User::factory()->staff()->create(['name' => 'Rina Kusuma']);

    $this->actingAs($admin)
        ->get(route('admin.accounts.index', ['participant_type' => 'staff']))
        ->assertOk()
        ->assertSee('Rina Kusuma')
        ->assertDontSee('Budi Santoso')
        ->assertDontSee(tableEmail('admin@dummyuniversity.ac.id'), false);
});

it('rejects an unknown filter value', function (string $field) {
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)
        ->from(route('admin.accounts.index'))
        ->get(route('admin.accounts.index', [$field => 'superuser']))
        ->assertRedirect(route('admin.accounts.index'))
        ->assertSessionHasErrors($field);
})->with(['role', 'participant_type']);

it('lists the newest account first', function () {
    $admin = User::factory()->admin()->create(['name' => 'Admin Kemahasiswaan', 'created_at' => now()->subDays(3)]);
    User::factory()->staff()->create(['name' => 'Akun Lama', 'created_at' => now()->subDays(2)]);
    User::factory()->staff()->create(['name' => 'Akun Baru', 'created_at' => now()->subDay()]);

    $this->actingAs($admin)
        ->get(route('admin.accounts.index'))
        ->assertOk()
        ->assertSeeInOrder(['Akun Baru', 'Akun Lama', 'Admin Kemahasiswaan']);
});

it('shows fifteen accounts per page', function () {
    $admin = User::factory()->admin()->create();
    User::factory()->count(15)->create();

    $this->actingAs($admin)
        ->get(route('admin.accounts.index'))
        ->assertOk()
        ->assertViewHas('users', fn ($users) => $users->count() === 15 && $users->total() === 16);
});

it('keeps the filters in the pagination links', function () {
    $admin = User::factory()->admin()->create();
    User::factory()->count(16)->create();

    $this->actingAs($admin)
        ->get(route('admin.accounts.index', ['role' => 'participant']))
        ->assertOk()
        ->assertSee('role=participant&page=2');
});

it('shows an empty state when no account matches', function () {
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)
        ->get(route('admin.accounts.index', ['search' => 'tidak-ada-akun-ini']))
        ->assertOk()
        ->assertSee('Tidak ada akun yang cocok');
});

it('creates an account and emails the set-password link', function (string $role) {
    Notification::fake();

    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)
        ->post(route('admin.accounts.store'), createAccountForm([
            'email' => '  UKM.Fotografi@DummyUniversity.ac.id ',
            'role' => $role,
        ]))
        ->assertRedirect(route('admin.accounts.index'))
        ->assertSessionHas('success', 'Akun UKM Fotografi dibuat. Tautan untuk membuat kata sandi dikirim ke ukm.fotografi@dummyuniversity.ac.id.');

    $user = User::where('email', 'ukm.fotografi@dummyuniversity.ac.id')->firstOrFail();

    expect($user->role)->toBe($role)
        ->and($user->participant_type)->toBeNull()
        ->and($user->email_verified_at)->toBeNull();

    $this->assertDatabaseHas('password_reset_tokens', ['email' => 'ukm.fotografi@dummyuniversity.ac.id']);

    Notification::assertSentTo($user, AccountCreated::class);
})->with(['organizer', 'admin']);

it('validates the create-account form', function (array $overrides, string $field, ?string $message = null) {
    Notification::fake();

    $admin = User::factory()->admin()->create();
    User::factory()->organizer()->create(['email' => 'karier@dummyuniversity.ac.id']);
    $count = User::count();

    $response = $this->actingAs($admin)
        ->from(route('admin.accounts.index'))
        ->post(route('admin.accounts.store'), createAccountForm($overrides))
        ->assertRedirect(route('admin.accounts.index'))
        ->assertSessionHasErrorsIn('createAccount', $field);

    if ($message !== null) {
        $response->assertSessionHasErrorsIn('createAccount', [$field => $message]);
    }

    expect(User::count())->toBe($count);

    Notification::assertNothingSent();
})->with([
    'missing name' => [['name' => ''], 'name'],
    'missing email' => [['email' => ''], 'email'],
    'missing role' => [['role' => ''], 'role'],
    'name too long' => [['name' => str_repeat('a', 101)], 'name'],
    'duplicate email' => [['email' => 'karier@dummyuniversity.ac.id'], 'email'],
    'student domain' => [['email' => 'budi@student.dummyuniversity.ac.id'], 'email', 'Email harus memakai domain @dummyuniversity.ac.id.'],
    'gmail domain' => [['email' => 'budi@gmail.com'], 'email', 'Email harus memakai domain @dummyuniversity.ac.id.'],
    'participant role' => [['role' => 'participant'], 'role'],
]);

it('limits account creation to six requests a minute', function () {
    Notification::fake();

    $admin = User::factory()->admin()->create();

    foreach (range(1, 6) as $i) {
        $this->actingAs($admin)
            ->post(route('admin.accounts.store'), createAccountForm(['email' => "unit{$i}@dummyuniversity.ac.id"]))
            ->assertRedirect(route('admin.accounts.index'));
    }

    $this->actingAs($admin)
        ->post(route('admin.accounts.store'), createAccountForm(['email' => 'unit7@dummyuniversity.ac.id']))
        ->assertTooManyRequests();
});

it('shows the rename form for an organizer', function () {
    $admin = User::factory()->admin()->create();
    $organizer = User::factory()->organizer()->create(['name' => 'Pusat Karier']);

    $this->actingAs($admin)
        ->get(route('admin.accounts.edit', $organizer))
        ->assertOk()
        ->assertViewIs('admin.accounts.edit')
        ->assertSee('Ubah nama unit')
        ->assertSee('value="Pusat Karier"', false)
        ->assertSee($organizer->email)
        ->assertSee('action="'.route('admin.accounts.update', $organizer).'"', false);
});

it('forbids renaming accounts that are not organizers', function (string $state, string $method, string $route) {
    $admin = User::factory()->admin()->create();
    $target = User::factory()->{$state}()->create(['name' => 'Nama Lama']);

    $this->actingAs($admin)
        ->{$method}(route($route, $target), ['name' => 'Nama Baru'])
        ->assertForbidden();

    expect($target->fresh()->name)->toBe('Nama Lama');
})->with(['admin', 'staff'])->with([
    'edit' => ['get', 'admin.accounts.edit'],
    'update' => ['put', 'admin.accounts.update'],
]);

it('saves the trimmed unit name', function () {
    $admin = User::factory()->admin()->create();
    $organizer = User::factory()->organizer()->create(['name' => 'Pusat Karier']);

    $this->actingAs($admin)
        ->put(route('admin.accounts.update', $organizer), ['name' => '  Pusat Karier dan Alumni  '])
        ->assertRedirect(route('admin.accounts.index'))
        ->assertSessionHas('success', 'Nama unit disimpan.');

    expect($organizer->fresh()->name)->toBe('Pusat Karier dan Alumni');
});

it('validates the unit name', function (string $name) {
    $admin = User::factory()->admin()->create();
    $organizer = User::factory()->organizer()->create(['name' => 'Pusat Karier']);

    $this->actingAs($admin)
        ->from(route('admin.accounts.edit', $organizer))
        ->put(route('admin.accounts.update', $organizer), ['name' => $name])
        ->assertRedirect(route('admin.accounts.edit', $organizer))
        ->assertSessionHasErrors('name');

    expect($organizer->fresh()->name)->toBe('Pusat Karier');
})->with([
    'missing' => [''],
    'too long' => [str_repeat('a', 101)],
]);

it('offers the rename action only on organizer rows', function () {
    $admin = User::factory()->admin()->create();
    $organizer = User::factory()->organizer()->create();
    $otherAdmin = User::factory()->admin()->create();
    $participant = User::factory()->staff()->create();

    $this->actingAs($admin)
        ->get(route('admin.accounts.index'))
        ->assertOk()
        ->assertSee('Ubah nama')
        ->assertSee('href="'.route('admin.accounts.edit', $organizer).'"', false)
        ->assertDontSee('href="'.route('admin.accounts.edit', $admin).'"', false)
        ->assertDontSee('href="'.route('admin.accounts.edit', $otherAdmin).'"', false)
        ->assertDontSee('href="'.route('admin.accounts.edit', $participant).'"', false);
});

it('lets long emails wrap only after the at sign and dots', function () {
    $this->blade('<x-email-address address="ukm.foto@dummyuniversity.ac.id" />')
        ->assertSee('ukm.<wbr>foto@<wbr>dummyuniversity.<wbr>ac.<wbr>id<wbr>', false);

    $this->blade('<x-email-address :address="$address" />', ['address' => '<b>ukm</b>@dummyuniversity.ac.id'])
        ->assertDontSee('<b>', false);
});

it('builds the account-created email and keeps the token out of the database copy', function () {
    $user = User::factory()->organizer()->unverified()->create(['email' => 'ukm.fotografi@dummyuniversity.ac.id']);
    $notification = new AccountCreated('rahasia-token');

    $mail = $notification->toMail($user);

    expect($mail->subject)->toBe('Akun Event Hub Anda telah dibuat')
        ->and($mail->actionText)->toBe('Buat kata sandi')
        ->and($mail->actionUrl)->toBe(route('password.reset', [
            'token' => 'rahasia-token',
            'email' => 'ukm.fotografi@dummyuniversity.ac.id',
        ]))
        ->and($notification->via($user))->toBe(['mail', 'database'])
        ->and($notification->toArray($user))->toBe(['message' => 'Akun Anda dibuat oleh admin Event Hub.'])
        ->and(json_encode($notification->toArray($user)))->not->toContain('rahasia-token');
});

it('resends the set-password link to an account without a password', function () {
    Notification::fake();

    $admin = User::factory()->admin()->create();
    $organizer = User::factory()->organizer()->unverified()->create();

    $this->actingAs($admin)
        ->from(route('admin.accounts.index'))
        ->post(route('admin.accounts.setup-link', $organizer))
        ->assertRedirect(route('admin.accounts.index'))
        ->assertSessionHas('success', "Tautan baru untuk membuat kata sandi dikirim ke {$organizer->email}.");

    Notification::assertSentToTimes($organizer, AccountCreated::class, 1);
});

it('forbids resending the link to verified or participant accounts', function (string $state, bool $verified) {
    Notification::fake();

    $admin = User::factory()->admin()->create();
    $factory = User::factory()->{$state}();
    $target = ($verified ? $factory : $factory->unverified())->create();

    $this->actingAs($admin)
        ->post(route('admin.accounts.setup-link', $target))
        ->assertForbidden();

    Notification::assertNothingSent();
})->with([
    'verified organizer' => ['organizer', true],
    'verified admin' => ['admin', true],
    'unverified participant' => ['staff', false],
]);

it('refuses a second resend within a minute', function () {
    Notification::fake();

    $admin = User::factory()->admin()->create();
    $organizer = User::factory()->organizer()->unverified()->create();

    $this->actingAs($admin)->post(route('admin.accounts.setup-link', $organizer));

    $this->actingAs($admin)
        ->from(route('admin.accounts.index'))
        ->post(route('admin.accounts.setup-link', $organizer))
        ->assertRedirect(route('admin.accounts.index'))
        ->assertSessionHas('error', 'Tautan untuk akun ini baru saja dikirim. Coba lagi setelah 1 menit.');

    Notification::assertSentToTimes($organizer, AccountCreated::class, 1);
});

it('lets the new account owner set a password and log in', function () {
    Notification::fake();

    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)->post(route('admin.accounts.store'), createAccountForm());

    $user = User::where('email', 'ukm.fotografi@dummyuniversity.ac.id')->firstOrFail();
    $token = null;

    Notification::assertSentTo($user, AccountCreated::class, function (AccountCreated $notification) use (&$token) {
        $token = $notification->token;

        return true;
    });

    auth()->logout();

    $this->post(route('password.update'), [
        'token' => $token,
        'email' => $user->email,
        'password' => ADMIN_ACCOUNT_NEW_PASSWORD,
        'password_confirmation' => ADMIN_ACCOUNT_NEW_PASSWORD,
    ])->assertRedirect(route('login'));

    expect($user->fresh()->hasVerifiedEmail())->toBeTrue();

    $this->post('/login', [
        'email' => $user->email,
        'password' => ADMIN_ACCOUNT_NEW_PASSWORD,
    ]);

    $this->assertAuthenticatedAs($user->fresh());
    expect(DB::table('password_reset_tokens')->where('email', $user->email)->exists())->toBeFalse();
});

it('shows the Kelola akun link in the navbar only to admins', function (string $state, bool $shown) {
    $user = User::factory()->{$state}()->create();

    $response = $this->actingAs($user)->get(route('home'))->assertOk();

    $shown
        ? $response->assertSee('Kelola akun')->assertSee('href="'.route('admin.accounts.index').'"', false)
        : $response->assertDontSee('Kelola akun');
})->with([
    'admin' => ['admin', true],
    'organizer' => ['organizer', false],
    'participant' => ['staff', false],
]);

it('shows the wide-screen clear-filters link only when a filter is active', function (array $query, bool $shown) {
    $admin = User::factory()->admin()->create();

    $link = '<a class="btn btn-link d-none d-sm-inline-block" href="'.route('admin.accounts.index').'">Hapus filter</a>';
    $response = $this->actingAs($admin)->get(route('admin.accounts.index', $query))->assertOk();

    $shown ? $response->assertSee($link, false) : $response->assertDontSee($link, false);
})->with([
    'no filters' => [[], false],
    'search' => [['search' => 'Budi'], true],
    'role' => [['role' => 'organizer'], true],
]);
